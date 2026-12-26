<?php

namespace App\Services\Streams;

use App\Models\Guild;
use App\Models\StreamAnnouncement;
use App\Models\StreamSource;
use App\Models\StreamSubscription;
use App\Services\Discord;
use App\Services\Premium;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Throwable;

class Announcer
{
    private const TWITCH_COLOR = 0x9146FF;

    private const YOUTUBE_COLOR = 0xFF0000;

    private const ENDED_COLOR = 0x4E5058;

    public function __construct(
        private readonly Discord $discord,
        private readonly Premium $premium,
        private readonly Twitch $twitch,
        private readonly YouTube $youtube,
    ) {}

    /**
     * Handles a Twitch stream that went live: marks the streamer as live and posts the announcement
     * on every server that follows them. With Server Premium, game and title filters are applied.
     * A stream that was already announced is skipped.
     *
     * @param  string  $userId  Twitch user ID.
     * @param  string  $streamId
     * @param  string|null  $startedAt  As Twitch sends it. Without it, now is used.
     */
    public function twitchOnline(string $userId, string $streamId, ?string $startedAt): void
    {
        $source = StreamSource::query()->where('platform', StreamSource::TWITCH)->where('external_id', $userId)->first();
        if (! $source || $source->live_item === $streamId) {
            return;
        }

        $source->update(['live_item' => $streamId, 'live_since' => $startedAt ? Carbon::parse($startedAt) : now()]);

        $stream = rescue(fn () => $this->twitch->stream($userId), report: false);
        $channel = $stream ? null : rescue(fn () => $this->twitch->channel($userId), report: false);

        $details = [
            'title' => $stream['title'] ?? $channel['title'] ?? '',
            'game' => $stream['game_name'] ?? $channel['game_name'] ?? '',
            'url' => $source->url(),
            'image' => isset($stream['thumbnail_url'])
                ? str_replace(['{width}', '{height}'], ['1280', '720'], $stream['thumbnail_url']).'?t='.time()
                : null,
            'color' => self::TWITCH_COLOR,
            'footer' => 'Twitch',
            'started' => $source->live_since,
        ];

        foreach ($source->subscriptions as $subscription) {
            $premium = $this->premium->isGuildPremium($subscription->guild);
            if (! $this->allowed($subscription, $premium)) {
                continue;
            }
            if ($premium && ! $subscription->matches($details['game'], $details['title'])) {
                continue;
            }

            $this->announce($subscription, $source, $streamId, 'live', $details, $premium);
        }
    }

    /**
     * Compares all followed Twitch streamers with who is live right now and announces or ends streams
     * that the webhooks missed.
     */
    public function syncTwitch(): void
    {
        $sources = StreamSource::query()->where('platform', StreamSource::TWITCH)->has('subscriptions')->get();
        if ($sources->isEmpty()) {
            return;
        }

        $streams = $this->twitch->streams($sources->pluck('external_id')->all());

        foreach ($sources as $source) {
            $stream = $streams[$source->external_id] ?? null;
            if ($stream && $source->live_item !== $stream['id']) {
                $this->twitchOnline($source->external_id, $stream['id'], $stream['started_at'] ?? null);
            } elseif (! $stream && $source->live_item) {
                $this->twitchOffline($source->external_id);
            }
        }
    }

    /**
     * Checks YouTube streams marked as live and clears the ones that ended. Does nothing without an API key.
     */
    public function syncYoutube(): void
    {
        $sources = StreamSource::query()->where('platform', StreamSource::YOUTUBE)->whereNotNull('live_item')->get();
        if ($sources->isEmpty() || ! $this->youtube->hasApiKey()) {
            return;
        }

        $videos = $this->youtube->videos($sources->pluck('live_item')->all());

        foreach ($sources as $source) {
            $video = $videos[$source->live_item] ?? null;
            if (! $video || $video['ended'] || $video['live'] !== 'live') {
                $source->update(['live_item' => null, 'live_since' => null]);
            }
        }
    }

    /**
     * Handles a Twitch stream that went offline. Every live announcement is marked as ended
     * and then kept, deleted or edited to show the duration and the VOD link, depending on
     * the server's setting (or the streamer's own setting with Server Premium).
     *
     * @param  string  $userId  Twitch user ID.
     */
    public function twitchOffline(string $userId): void
    {
        $source = StreamSource::query()->where('platform', StreamSource::TWITCH)->where('external_id', $userId)->first();
        if (! $source || ! $source->live_item) {
            return;
        }

        $streamId = $source->live_item;
        $since = $source->live_since;
        $source->update(['live_item' => null, 'live_since' => null]);

        $announcements = StreamAnnouncement::query()
            ->with('subscription')
            ->where('item_id', $streamId)
            ->whereNull('ended_at')
            ->whereIn('stream_subscription_id', $source->subscriptions()->pluck('id'))
            ->get();

        $vod = null;
        foreach ($announcements as $announcement) {
            $announcement->update(['ended_at' => now()]);
            $subscription = $announcement->subscription;
            $guild = Guild::find($subscription->guild);
            $action = $this->premium->isGuildPremium($subscription->guild) && $subscription->end_action !== 'default'
                ? $subscription->end_action
                : ($guild?->stream_end_action ?? 'keep');

            if (! $announcement->message_id || $action === 'keep' || $guild?->left_at) {
                continue;
            }

            try {
                if ($action === 'delete') {
                    $this->discord->deleteMessage($announcement->channel_id, $announcement->message_id);

                    continue;
                }

                $vod ??= rescue(fn () => $this->twitch->latestArchive($userId), report: false) ?: [];
                $this->discord->editMessage($announcement->channel_id, $announcement->message_id, [
                    'embeds' => [$this->endedEmbed($source, $since, $vod['url'] ?? null, $guild?->messageLocale() ?? 'en')],
                    'allowed_mentions' => ['parse' => []],
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Handles new entries from a YouTube feed. Entries older than two days are skipped, the rest is
     * announced as a video, a live stream or an upcoming stream. Videos that already ended are skipped.
     *
     * @param  list<array{video: string, channel: string, title: string, published: ?string}>  $entries  As YouTube::parseFeed() returns them.
     */
    public function youtubeEntries(array $entries): void
    {
        $fresh = array_values(array_filter($entries, fn ($e) => $e['published'] === null
            || CarbonImmutable::parse($e['published'])->greaterThan(now()->subDays(2))));
        if ($fresh === []) {
            return;
        }

        $details = rescue(fn () => $this->youtube->videos(array_column($fresh, 'video')), [], report: false);

        foreach ($fresh as $entry) {
            $source = StreamSource::query()->where('platform', StreamSource::YOUTUBE)->where('external_id', $entry['channel'])->first();
            if (! $source) {
                continue;
            }

            $video = $details[$entry['video']] ?? null;
            if ($video && $video['ended']) {
                continue;
            }

            $kind = match ($video['live'] ?? 'none') {
                'live' => 'live',
                'upcoming' => 'upcoming',
                default => 'video',
            };

            $this->publishYoutube($source, $entry['video'], $video['title'] ?? $entry['title'], $kind, $video['thumbnail'] ?? null);
        }
    }

    /**
     * Announces a YouTube video or stream on every server that follows the channel and wants this kind.
     * Upcoming streams are only remembered, so they aren't announced twice once they go live.
     *
     * @param  StreamSource  $source
     * @param  string  $videoId
     * @param  string  $title
     * @param  string  $kind  video, live or upcoming.
     * @param  string|null  $thumbnail
     */
    public function publishYoutube(StreamSource $source, string $videoId, string $title, string $kind, ?string $thumbnail): void
    {
        $details = [
            'title' => $title,
            'game' => '',
            'url' => 'https://www.youtube.com/watch?v='.$videoId,
            'image' => $thumbnail ?? "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg",
            'color' => self::YOUTUBE_COLOR,
            'footer' => $kind === 'video' ? 'YouTube' : 'YouTube Live',
            'started' => now(),
        ];

        if ($kind === 'live' && $source->live_item !== $videoId) {
            $source->update(['live_item' => $videoId, 'live_since' => now()]);
        }

        foreach ($source->subscriptions as $subscription) {
            if ($kind === 'video' && ! $subscription->notify_videos) {
                continue;
            }
            if ($kind !== 'video' && ! $subscription->notify_live) {
                continue;
            }

            $premium = $this->premium->isGuildPremium($subscription->guild);
            if (! $this->allowed($subscription, $premium)) {
                continue;
            }
            $keyword = mb_strtolower(trim((string) $subscription->filter_title));
            if ($premium && $keyword !== '' && ! str_contains(mb_strtolower($title), $keyword)) {
                continue;
            }

            if ($kind === 'upcoming') {
                StreamAnnouncement::query()->firstOrCreate(
                    ['stream_subscription_id' => $subscription->id, 'item_id' => $videoId],
                    ['kind' => 'upcoming'],
                );

                continue;
            }

            $this->announce($subscription, $source, $videoId, $kind, $details, $premium);
        }
    }

    /**
     * Checks whether a subscription may post. Without Server Premium only the first few subscriptions
     * of a server do (see StreamSubscription::freeIds()).
     */
    private function allowed(StreamSubscription $subscription, bool $premium): bool
    {
        return $premium || in_array((int) $subscription->id, StreamSubscription::freeIds($subscription->guild), true);
    }

    /**
     * Posts the announcement for one subscription, unless it was already posted or the bot left the server.
     * Fills in the message template and mentions the notify role. With Server Premium,
     * the subscription's own channel, message and role are used instead of the server's.
     *
     * @param  StreamSubscription  $subscription
     * @param  StreamSource  $source
     * @param  string  $itemId  Twitch stream ID or YouTube video ID.
     * @param  string  $kind  live or video.
     * @param  array{title: string, game: string, url: string, image: ?string, color: int, footer: string, started: mixed}  $details
     * @param  bool  $premium
     */
    private function announce(StreamSubscription $subscription, StreamSource $source, string $itemId, string $kind, array $details, bool $premium): void
    {
        $guild = Guild::find($subscription->guild);
        if ($guild?->left_at) {
            return;
        }
        $channel = ($premium && $subscription->channel) ? $subscription->channel : $guild?->stream;
        if (! $guild || ! $channel) {
            return;
        }

        $announcement = StreamAnnouncement::query()->firstOrCreate(
            ['stream_subscription_id' => $subscription->id, 'item_id' => $itemId],
            ['kind' => $kind],
        );
        if ($announcement->message_id) {
            return;
        }

        $template = $kind === 'video'
            ? (($premium && $subscription->video_message) ? $subscription->video_message : ($guild->stream_video_msg ?: Guild::DEFAULT_VIDEO_MESSAGE))
            : (($premium && $subscription->message) ? $subscription->message : ($guild->stream_msg ?: Guild::DEFAULT_STREAM_MESSAGE));
        $role = ($premium && $subscription->role) ? $subscription->role : $guild->notify;

        $content = strtr($template, [
            '&channel' => $this->escapeMarkdown($source->name),
            '&streamer' => $this->escapeMarkdown($source->name),
            '&title' => $this->escapeMarkdown($details['title']),
            '&game' => $this->escapeMarkdown($details['game']),
            '&link' => $details['url'],
            '&role' => $role ? "<@&{$role}>" : '',
        ]);
        $content = trim(preg_replace('/ {2,}/', ' ', $content));

        try {
            $messageId = $this->discord->sendMessage($channel, [
                'content' => mb_substr($content, 0, 2000),
                'embeds' => [$this->embed($source, $details)],
                'allowed_mentions' => ['parse' => [], 'roles' => $role ? [$role] : []],
            ]);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $announcement->update([
            'kind' => $kind,
            'channel_id' => $channel,
            'message_id' => $messageId,
            'started_at' => $details['started'],
        ]);
    }

    /**
     * Escapes Discord markdown characters, so a title like *Hello* isn't shown in italics.
     */
    private function escapeMarkdown(?string $text): string
    {
        return preg_replace('/([\\\\*_~`|\[\]])/', '\\\\$1', (string) $text);
    }

    /**
     * @param  StreamSource  $source
     * @param  array{title: string, game: string, url: string, image: ?string, color: int, footer: string, started: mixed}  $details
     * @return array<string, mixed>
     */
    private function embed(StreamSource $source, array $details): array
    {
        return array_filter([
            'author' => array_filter(['name' => $source->name, 'url' => $source->url(), 'icon_url' => $source->avatar_url]),
            'title' => mb_substr($details['title'] ?: $source->name, 0, 256),
            'url' => $details['url'],
            'color' => $details['color'],
            'fields' => $details['game'] !== '' ? [['name' => 'Game', 'value' => mb_substr($details['game'], 0, 1024), 'inline' => true]] : null,
            'image' => $details['image'] ? ['url' => $details['image']] : null,
            'footer' => ['text' => $details['footer']],
            'timestamp' => $details['started']?->toIso8601String(),
        ]);
    }

    /**
     * Builds the embed that replaces a Twitch announcement when the stream ended,
     * with the duration and a link to the VOD if there is one.
     *
     * @return array<string, mixed>
     */
    private function endedEmbed(StreamSource $source, ?Carbon $since, ?string $vod, string $locale): array
    {
        $minutes = $since ? (int) $since->diffInMinutes(now(), true) : null;
        $duration = $minutes !== null ? sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60) : null;

        return array_filter([
            'author' => array_filter(['name' => $source->name, 'url' => $source->url(), 'icon_url' => $source->avatar_url]),
            'title' => __('streams.ended_title', [], $locale),
            'url' => $vod ?? $source->url(),
            'color' => self::ENDED_COLOR,
            'description' => implode("\n", array_filter([
                $duration ? __('streams.ended_duration', ['duration' => $duration], $locale) : null,
                $vod ? '['.__('streams.ended_vod', [], $locale).']('.$vod.')' : null,
            ])) ?: null,
            'footer' => ['text' => 'Twitch'],
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
