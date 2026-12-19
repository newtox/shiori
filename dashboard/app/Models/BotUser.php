<?php

namespace App\Models;

use App\Support\Level;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BotUser extends Model
{
    public const DEFAULT_LANGUAGE = 'en_us';

    public const DEFAULT_COLOR = '#7289da';

    public const COLOR_REGEX = '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/';

    protected $table = 'users';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['id', 'language', 'color'];

    protected $attributes = [
        'language' => self::DEFAULT_LANGUAGE,
        'color' => self::DEFAULT_COLOR,
    ];

    protected function casts(): array
    {
        return [
            'xp' => 'integer',
            'background_id' => 'integer',
            'frame_id' => 'integer',
            'bar_id' => 'integer',
            'credits' => 'integer',
            'commands_used' => 'integer',
            'daily_streak' => 'integer',
            'xp_at' => 'datetime',
            'daily_at' => 'datetime',
            'tag_slots' => 'integer',
        ];
    }

    /**
     * Returns the bot languages with their display names, e.g. de => Deutsch.
     *
     * @return array<string, string>
     */
    public static function languages(): array
    {
        return collect(config('app.locales'))->mapWithKeys(fn ($l) => [$l['bot'] => $l['name']])->all();
    }

    /**
     * Loads the user's bot settings, or a new unsaved row if they have none yet.
     */
    public static function forDiscordId(string $id): self
    {
        return static::firstOrNew(['id' => $id]);
    }

    public function background(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'background_id');
    }

    public function frame(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'frame_id');
    }

    public function bar(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'bar_id');
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(ShopItem::class, 'user_backgrounds', 'user', 'background_id')
            ->withPivot('created_at');
    }

    /**
     * Returns the ID of the equipped item of a type, or null if none is equipped.
     *
     * @param  string  $type  A key of ShopItem::COLUMNS.
     */
    public function equippedId(string $type): ?int
    {
        return $this->{ShopItem::COLUMNS[$type]};
    }

    /**
     * @return array{level: int, current: int, needed: int}
     */
    public function level(): array
    {
        return Level::fromXp((int) $this->xp);
    }

    /**
     * Checks whether the user may use an item: free items count as owned while they are in the shop.
     */
    public function owns(ShopItem $item): bool
    {
        return ($item->isFree() && $item->isAvailable()) || $this->items()->whereKey($item->id)->exists();
    }
}
