<?php

namespace App\Support;

use App\Models\BotUser;
use App\Models\StarboardPost;
use App\Models\Tag;
use App\Services\Discord;
use Illuminate\Support\Facades\Cache;

class BotStats
{
    /**
     * Counts servers, users with XP, tags and starboard posts for the home page.
     * The counts are cached for ten minutes. A count is null if it couldn't be loaded.
     *
     * @return array{servers: ?int, users: ?int, tags: ?int, starboard: ?int}
     */
    public static function summary(Discord $discord): array
    {
        return Cache::remember('home:stats', 600, fn () => [
            'servers' => rescue(fn () => count($discord->botGuildIds()), null, report: false),
            'users' => rescue(fn () => BotUser::query()->where('xp', '>', 0)->count(), null, report: false),
            'tags' => rescue(fn () => Tag::query()->count(), null, report: false),
            'starboard' => rescue(fn () => StarboardPost::query()->count(), null, report: false),
        ]);
    }
}
