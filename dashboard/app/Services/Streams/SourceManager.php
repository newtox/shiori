<?php

namespace App\Services\Streams;

use App\Models\StreamSource;
use App\Models\StreamSubscription;
use App\Services\Premium;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SourceManager
{
    public function __construct(
        private readonly Twitch $twitch,
        private readonly YouTube $youtube,
        private readonly Premium $premium,
    ) {}

    /**
     * Returns how many streamers the server may follow: more with Server Premium.
     */
    public function limit(string $guildId): int
    {
        return $this->premium->isGuildPremium($guildId)
            ? config('shiori.streams.premium_limit')
            : config('shiori.streams.free_limit');
    }

    /**
     * Adds a Twitch streamer or YouTube channel to the server. Several servers share one source,
     * so webhooks are only registered once. A streamer who is live right now is marked as such,
     * so the current stream isn't announced.
     *
     * @param  string  $guildId
     * @param  string  $platform  StreamSource::TWITCH or StreamSource::YOUTUBE.
     * @param  string  $input  Login, link, channel ID or @handle, as the user typed it.
     *
     * @throws RuntimeException with a translation key, e.g. streams.limit, streams.not_found or streams.already_added
     */
    public function add(string $guildId, string $platform, string $input): StreamSubscription
    {
        if (StreamSubscription::query()->where('guild', $guildId)->count() >= $this->limit($guildId)) {
            throw new RuntimeException('streams.limit');
        }

        $source = match ($platform) {
            StreamSource::TWITCH => $this->twitchSource($input),
            StreamSource::YOUTUBE => $this->youtubeSource($input),
            default => throw new RuntimeException('streams.not_found'),
        };

        if (StreamSubscription::query()->where('guild', $guildId)->where('stream_source_id', $source->id)->exists()) {
            throw new RuntimeException('streams.already_added');
        }

        $this->ensureHooks($source);
        $this->markLive($source);

        return StreamSubscription::create(['guild' => $guildId, 'stream_source_id' => $source->id]);
    }

    /**
     * Removes a subscription. If no server follows the source anymore, its webhooks are removed too.
     */
    public function remove(StreamSubscription $subscription): void
    {
        $source = $subscription->source;
        $subscription->delete();

        if ($source && ! $source->subscriptions()->exists()) {
            $this->dropSource($source);
        }
    }

    /**
     * Makes sure the platform notifies Shiori: Twitch EventSub for online and offline,
     * or a YouTube WebSub subscription that is renewed if it runs out within two days. Errors are only reported.
     */
    public function ensureHooks(StreamSource $source): void
    {
        try {
            if ($source->platform === StreamSource::TWITCH) {
                $source->twitch_online_sub ??= $this->twitch->subscribe('stream.online', $source->external_id);
                $source->twitch_offline_sub ??= $this->twitch->subscribe('stream.offline', $source->external_id);
                $source->save();
            } elseif (! $source->websub_expires_at || $source->websub_expires_at->lessThan(now()->addDays(2))) {
                $this->youtube->subscribe($source->external_id);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Marks a Twitch streamer as live if they are streaming right now.
     */
    public function markLive(StreamSource $source): void
    {
        if ($source->platform !== StreamSource::TWITCH || $source->live_item) {
            return;
        }

        $stream = rescue(fn () => $this->twitch->stream($source->external_id), report: false);
        if (isset($stream['id'])) {
            $source->update([
                'live_item' => $stream['id'],
                'live_since' => isset($stream['started_at']) ? Carbon::parse($stream['started_at']) : now(),
            ]);
        }
    }

    /**
     * Removes the platform webhooks of a source and deletes it.
     */
    public function dropSource(StreamSource $source): void
    {
        try {
            if ($source->platform === StreamSource::TWITCH) {
                foreach (array_filter([$source->twitch_online_sub, $source->twitch_offline_sub]) as $id) {
                    $this->twitch->unsubscribe($id);
                }
            } else {
                $this->youtube->subscribe($source->external_id, 'unsubscribe');
            }
        } catch (Throwable $e) {
            report($e);
        }

        $source->delete();
    }

    /**
     * Finds the Twitch user for a login or link and saves it as a source.
     *
     * @throws RuntimeException streams.not_found or streams.twitch_error
     */
    private function twitchSource(string $input): StreamSource
    {
        $login = strtolower(trim(preg_replace('~^(?:https?://)?(?:www\.|m\.)?twitch\.tv/~i', '', trim($input)), '/@ '));
        if (! preg_match('/^[a-z0-9_]{3,25}$/', $login)) {
            throw new RuntimeException('streams.not_found');
        }

        try {
            $user = $this->twitch->user($login);
        } catch (ConnectionException|RequestException|RuntimeException $e) {
            report($e);
            throw new RuntimeException('streams.twitch_error');
        }

        if (! $user) {
            throw new RuntimeException('streams.not_found');
        }

        return StreamSource::query()->updateOrCreate(
            ['platform' => StreamSource::TWITCH, 'external_id' => $user['id']],
            ['login' => $user['login'], 'name' => $user['display_name'] ?: $user['login'], 'avatar_url' => $user['profile_image_url'] ?? null],
        );
    }

    /**
     * Finds the YouTube channel for an ID, link or @handle and saves it as a source.
     *
     * @throws RuntimeException streams.not_found or streams.youtube_unreachable
     * @throws PlatformException streams.youtube_api_error, with YouTube's reason
     */
    private function youtubeSource(string $input): StreamSource
    {
        try {
            $channel = $this->youtube->resolve($input);
        } catch (RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'streams.')) {
                throw $e;
            }
            report($e);
            throw new RuntimeException('streams.youtube_unreachable');
        } catch (ConnectionException $e) {
            report($e);
            throw new RuntimeException('streams.youtube_unreachable');
        } catch (RequestException $e) {
            report($e);
            throw new PlatformException('streams.youtube_api_error', ['reason' => $this->youtubeReason($e)]);
        }

        if (! $channel) {
            throw new RuntimeException('streams.not_found');
        }

        return StreamSource::query()->updateOrCreate(
            ['platform' => StreamSource::YOUTUBE, 'external_id' => $channel['id']],
            ['login' => $channel['handle'], 'name' => $channel['name'], 'avatar_url' => $channel['avatar']],
        );
    }

    /**
     * Returns YouTube's error message for the user, or the HTTP status if there is none.
     */
    private function youtubeReason(RequestException $e): string
    {
        $message = trim(strip_tags((string) $e->response->json('error.message')));

        return Str::limit($message !== '' ? $message : 'HTTP '.$e->response->status(), 200);
    }
}
