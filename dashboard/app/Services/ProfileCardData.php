<?php

namespace App\Services;

use App\Models\BotUser;
use App\Models\Guild;
use App\Models\MemberLevel;
use App\Models\ShopItem;
use App\Support\Level;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ProfileCardData
{
    public const AVATAR_DIR = 'avatars';

    public function __construct(private readonly Discord $discord) {}

    /**
     * Collects everything ProfileCard::render() needs for a user: the equipped items, avatar, accent color,
     * level and stats. Server level and rank are only added if levels are on for that server.
     * The avatar is raw image data and the stats are already formatted.
     *
     * @param  string  $userId
     * @param  string|null  $guildId  The server the card is shown for.
     * @param  array<string, ShopItem>  $previews  Items to show instead of the equipped ones, keyed by type, e.g. in the shop preview.
     * @return array{background: ?array{path: ?string, animated: bool}, frame: ?array{path: ?string, animated: bool}, bar: ?array{path: ?string, animated: bool}, avatar: ?string, avatar_animated: ?array{path: string, animated: true}, accent: string, level: array{level: int, current: int, needed: int}, stats: array<string, string>}
     */
    public function build(string $userId, ?string $guildId = null, array $previews = []): array
    {
        $user = BotUser::forDiscordId($userId);

        $items = [];
        foreach (ShopItem::TYPES as $type) {
            $item = $previews[$type] ?? null;
            if ($item === null) {
                $id = $user->equippedId($type);
                $item = $id ? ShopItem::query()->ofType($type)->find($id) : null;
            }
            $items[$type] = $item && $item->type === $type ? ['path' => $item->path(), 'animated' => $item->animated] : null;
        }

        $stats = [];

        if ($guildId && Guild::query()->whereKey($guildId)->value('levels_enabled')) {
            $xp = (int) MemberLevel::query()->where('guild', $guildId)->where('user', $userId)->value('xp');
            $stats['Server Level'] = $this->number(Level::fromXp($xp)['level']);
            $stats['Server Rank'] = $xp > 0
                ? '#'.$this->number(MemberLevel::query()->where('guild', $guildId)->where('xp', '>', $xp)->count() + 1)
                : '–';
        }

        $stats['Credits'] = $this->number((int) $user->credits);
        $stats['Commands'] = $this->number((int) $user->commands_used);

        return [
            'background' => $items[ShopItem::BACKGROUND],
            'frame' => $items[ShopItem::FRAME],
            'bar' => $items[ShopItem::BAR],
            'avatar' => $this->avatar($userId),
            'avatar_animated' => $this->animatedAvatar($userId),
            'accent' => $user->color ?: BotUser::DEFAULT_COLOR,
            'level' => $user->level(),
            'stats' => $stats,
        ];
    }

    /**
     * Downloads the user's avatar as a still image and caches it for an hour.
     * Returns the raw image data, or null if it couldn't be loaded.
     */
    private function avatar(string $userId): ?string
    {
        $cached = Cache::remember("card:avatar:{$userId}", 3600, function () use ($userId) {
            try {
                $profile = $this->discord->user($userId);
                $url = isset($profile['avatar'])
                    ? "https://cdn.discordapp.com/avatars/{$userId}/{$profile['avatar']}.png?size=256"
                    : 'https://cdn.discordapp.com/embed/avatars/'.(((int) $userId >> 22) % 6).'.png';

                $response = Http::timeout(5)->get($url);

                return $response->successful() ? base64_encode($response->body()) : '';
            } catch (\Throwable $e) {
                report($e);

                return '';
            }
        });

        return $cached !== '' ? base64_decode($cached) : null;
    }

    /**
     * Downloads the user's animated avatar once and keeps it on disk.
     * Returns null if the avatar isn't animated or couldn't be downloaded.
     *
     * @return array{path: string, animated: true}|null
     */
    private function animatedAvatar(string $userId): ?array
    {
        $hash = rescue(fn () => $this->discord->user($userId)['avatar'] ?? null, null, report: false);
        if (! is_string($hash) || ! str_starts_with($hash, 'a_') || ! preg_match('/^a_[0-9a-f]+$/', $hash)) {
            return null;
        }

        $disk = Storage::disk('local');
        $file = self::AVATAR_DIR."/{$userId}-{$hash}.gif";

        if (! $disk->exists($file)) {
            try {
                $response = Http::timeout(8)->get("https://cdn.discordapp.com/avatars/{$userId}/{$hash}.gif?size=256");
            } catch (\Throwable) {
                return null;
            }
            if (! $response->successful() || ! str_starts_with($response->body(), 'GIF')) {
                return null;
            }
            $disk->put($file, $response->body());
        }

        return ['path' => $disk->path($file), 'animated' => true];
    }

    /**
     * Formats a number with spaces as thousands separators, e.g. 12 345.
     */
    private function number(int $value): string
    {
        return number_format($value, 0, '', ' ');
    }
}
