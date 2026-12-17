<?php

namespace App\Support;

class DomainList
{
    private const PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/';

    /**
     * Splits user input into domains. Accepts links and email addresses too: the scheme, path, port,
     * www. and *. are cut off, so https://www.example.com/x becomes example.com.
     *
     * @return list<string>
     */
    public static function entries(string $input): array
    {
        return collect(preg_split('/[\s,;]+/', mb_strtolower($input)) ?: [])
            ->map(fn (string $entry) => self::normalize($entry))
            ->filter(fn (string $entry) => $entry !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Returns the entries that aren't valid domains, to show them as an error.
     *
     * @return list<string>
     */
    public static function invalid(string $input): array
    {
        return array_values(array_filter(self::entries($input), fn (string $entry) => ! preg_match(self::PATTERN, $entry)));
    }

    /**
     * Returns the valid domains one per line for the database, or null if there are none.
     */
    public static function serialize(string $input): ?string
    {
        $valid = array_filter(self::entries($input), fn (string $entry) => preg_match(self::PATTERN, $entry));

        return $valid === [] ? null : implode("\n", $valid);
    }

    /**
     * Cuts a link or email address down to its domain.
     */
    private static function normalize(string $entry): string
    {
        $entry = preg_replace('~^[a-z][a-z0-9+.-]*://~', '', trim($entry));
        $entry = preg_replace('~[/?#].*$~', '', $entry);
        $entry = preg_replace('~^.*@~', '', $entry);
        $entry = preg_replace('~:\d+$~', '', $entry);
        $entry = preg_replace('~^(\*\.|www\.)~', '', $entry);

        return rtrim($entry, '.');
    }
}
