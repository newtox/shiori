<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotStatus extends Model
{
    public const OFFLINE_AFTER_MINUTES = 3;

    protected $table = 'bot_status';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'guilds' => 'integer',
            'latency_ms' => 'integer',
            'memory_bytes' => 'integer',
            'memory_peak_bytes' => 'integer',
        ];
    }

    /**
     * Returns the status the bot last reported, or null if it hasn't reported yet or the database isn't reachable.
     */
    public static function current(): ?self
    {
        return rescue(fn () => static::query()->find(1), null, report: false);
    }

    /**
     * Checks whether the bot is known to be offline. Unknown counts as online.
     */
    public static function offline(): bool
    {
        $status = static::current();

        return $status !== null && ! $status->online();
    }

    public function online(): bool
    {
        return $this->heartbeat_at !== null && $this->heartbeat_at->gt(now()->subMinutes(self::OFFLINE_AFTER_MINUTES));
    }
}
