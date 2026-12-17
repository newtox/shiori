<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

final class Timezone
{
    public const COOKIE = 'tz';

    /**
     * Returns the user's time zone from the cookie the browser sets, or the app's time zone if it's missing or invalid.
     */
    public static function current(): string
    {
        $timezone = (string) request()->cookie(self::COOKIE);

        return in_array($timezone, timezone_identifiers_list(), true)
            ? $timezone
            : config('app.timezone');
    }

    /**
     * Formats a date in the user's time zone and language. Returns null for null.
     *
     * @param  DateTimeInterface|null  $value
     * @param  string  $format  An isoFormat format, e.g. lll.
     */
    public static function format(?DateTimeInterface $value, string $format = 'lll'): ?string
    {
        if ($value === null) {
            return null;
        }

        return Carbon::instance($value)
            ->setTimezone(self::current())
            ->locale(app()->getLocale())
            ->isoFormat($format);
    }
}
