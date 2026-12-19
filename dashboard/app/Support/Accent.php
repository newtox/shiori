<?php

namespace App\Support;

use App\Models\BotUser;
use App\Models\DashboardUser;

class Accent
{
    public const DEFAULT = '#6dbe33';

    private const BACKGROUND = '#1e1f22';

    private const DARK_TEXT = '#101113';

    /**
     * Returns the color palette for the dashboard, based on the user's profile color.
     *
     * @return array{accent: string, on: string, fg: string}
     */
    public static function forUser(?DashboardUser $user): array
    {
        $color = $user ? (string) $user->botSettings()->color : self::DEFAULT;

        return self::palette($color);
    }

    /**
     * Builds the colors the dashboard uses from one accent color. The on value is the text color
     * on the accent, fg is the accent lightened until it's readable as text on the dark background.
     *
     * @return array{accent: string, on: string, fg: string}
     */
    public static function palette(string $color): array
    {
        $accent = self::normalize($color);

        return [
            'accent' => $accent,
            'on' => self::onAccent($accent),
            'fg' => self::readable($accent),
        ];
    }

    /**
     * Builds Shiori's fallback icon, an "s" on a circle in the accent color, as a data URI.
     * Used as favicon when Discord can't deliver the bot's avatar.
     *
     * @param  array{accent: string, on: string, fg: string}  $palette  From palette() or forUser().
     */
    public static function icon(array $palette): string
    {
        return 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="32" fill="'.$palette['accent'].'"/><text x="32" y="44" text-anchor="middle" font-family="sans-serif" font-size="36" font-weight="700" fill="'.$palette['on'].'">s</text></svg>');
    }

    /**
     * Turns a hex color into lowercase six-digit form (#abc becomes #aabbcc).
     * Invalid colors fall back to DEFAULT.
     */
    public static function normalize(string $hex): string
    {
        if (! preg_match(BotUser::COLOR_REGEX, $hex)) {
            return self::DEFAULT;
        }

        $hex = strtolower($hex);

        if (strlen($hex) === 4) {
            $hex = '#'.$hex[1].$hex[1].$hex[2].$hex[2].$hex[3].$hex[3];
        }

        return $hex;
    }

    /**
     * Picks white or dark text for the accent, whichever is readable on it.
     */
    public static function onAccent(string $hex): string
    {
        return self::contrast($hex, '#ffffff') >= 3 ? '#ffffff' : self::DARK_TEXT;
    }

    /**
     * Lightens the color step by step until it reaches a contrast of 4.5 on the dashboard background,
     * so it can be used for text.
     */
    public static function readable(string $hex): string
    {
        for ($t = 0.0; $t <= 1.0; $t += 0.1) {
            $mixed = self::mix($hex, '#ffffff', $t);

            if (self::contrast($mixed, self::BACKGROUND) >= 4.5) {
                return $mixed;
            }
        }

        return '#ffffff';
    }

    /**
     * Calculates the contrast ratio of two colors as defined by WCAG, from 1 to 21.
     */
    public static function contrast(string $a, string $b): float
    {
        [$hi, $lo] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    /**
     * Calculates the relative brightness of a color as defined by WCAG, from 0 to 1.
     */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $v) {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * Mixes two colors. t = 0 gives a, t = 1 gives b.
     */
    private static function mix(string $a, string $b, float $t): string
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);

        return sprintf('#%02x%02x%02x', ...array_map(
            fn ($i) => (int) round($ca[$i] + ($cb[$i] - $ca[$i]) * $t),
            [0, 1, 2],
        ));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }
}
