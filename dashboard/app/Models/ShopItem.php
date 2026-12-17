<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ShopItem extends Model
{
    public const WIDTH = 1000;

    public const HEIGHT = 600;

    public const BACKGROUND = 'background';

    public const FRAME = 'frame';

    public const BAR = 'bar';

    public const TYPES = [self::BACKGROUND, self::FRAME, self::BAR];

    public const COLUMNS = [
        self::BACKGROUND => 'background_id',
        self::FRAME => 'frame_id',
        self::BAR => 'bar_id',
    ];

    protected $table = 'backgrounds';

    protected $fillable = ['name', 'type', 'file', 'animated', 'price', 'sku_id', 'active', 'sort'];

    protected $attributes = [
        'type' => self::BACKGROUND,
        'animated' => false,
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'active' => 'boolean',
            'animated' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * Returns the absolute path of an item file in the backgrounds folder, or null if it doesn't exist.
     */
    public static function pathFor(string $file): ?string
    {
        $file = basename($file);
        $disk = Storage::disk('local');

        return $disk->exists("backgrounds/{$file}") ? $disk->path("backgrounds/{$file}") : null;
    }

    public function path(): ?string
    {
        return self::pathFor($this->file);
    }

    public function url(): string
    {
        return route('backgrounds.show', ['background' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }

    /**
     * Returns the bot_users column that stores which item of this type is equipped.
     */
    public function column(): string
    {
        return self::COLUMNS[$this->type] ?? self::COLUMNS[self::BACKGROUND];
    }

    /**
     * Checks whether the item costs nothing, neither credits nor money.
     */
    public function isFree(): bool
    {
        return $this->price === 0 && ! $this->forMoney();
    }

    /**
     * Checks whether the item is sold in the Discord store for real money instead of credits.
     */
    public function forMoney(): bool
    {
        return $this->sku_id !== null && $this->sku_id !== '';
    }

    public function scopeInShop($query)
    {
        return $query->where('active', true)->orderBy('sort')->orderBy('price')->orderBy('id');
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }
}
