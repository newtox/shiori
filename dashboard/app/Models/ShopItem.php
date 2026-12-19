<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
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

    protected $fillable = ['name', 'type', 'file', 'animated', 'price', 'sku_id', 'active', 'sort', 'season_from', 'season_to'];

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

    /**
     * Checks whether the item is only sold during a season of the year.
     */
    public function isSeasonal(): bool
    {
        return $this->season_from !== null && $this->season_to !== null;
    }

    /**
     * Checks whether the day lies in the item's season. Items without a season are always in season.
     */
    public function inSeason(?CarbonInterface $day = null): bool
    {
        if (! $this->isSeasonal()) {
            return true;
        }

        return self::seasonContains($this->season_from, $this->season_to, ($day ?? Carbon::now())->format('m-d'));
    }

    /**
     * Checks whether the item can be bought right now: it is in the shop and in season.
     */
    public function isAvailable(): bool
    {
        return $this->active && $this->inSeason();
    }

    /**
     * Checks whether a day ("MM-DD") lies in a season. Seasons may wrap around New Year, e.g. 12-01 to 01-06.
     */
    public static function seasonContains(string $from, string $to, string $day): bool
    {
        return $from <= $to
            ? $day >= $from && $day <= $to
            : $day >= $from || $day <= $to;
    }

    /**
     * Formats a season day ("MM-DD") in the current language, e.g. 6 Jan.
     */
    public static function formatSeasonDay(string $day): string
    {
        [$month, $date] = array_map('intval', explode('-', $day));

        // 2000 is a leap year, so 02-29 is a valid season day.
        return Carbon::create(2000, $month, $date)->locale(app()->getLocale())->isoFormat(__('shop.season_day_format'));
    }

    public function scopeInShop($query)
    {
        return $query->available()->orderBy('sort')->orderBy('price')->orderBy('id');
    }

    /**
     * Only items that can be bought right now: in the shop and in season.
     */
    public function scopeAvailable($query, ?CarbonInterface $day = null)
    {
        $today = ($day ?? Carbon::now())->format('m-d');

        return $query->where('active', true)->where(fn ($q) => $q
            ->whereNull('season_from')
            ->orWhereNull('season_to')
            ->orWhere(fn ($q) => $q->whereColumn('season_from', '<=', 'season_to')->where('season_from', '<=', $today)->where('season_to', '>=', $today))
            ->orWhere(fn ($q) => $q->whereColumn('season_from', '>', 'season_to')->where(fn ($q) => $q->where('season_from', '<=', $today)->orWhere('season_to', '>=', $today))));
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }
}
