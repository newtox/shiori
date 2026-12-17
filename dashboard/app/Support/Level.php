<?php

namespace App\Support;

final class Level
{
    /**
     * Returns the XP needed to get from this level to the next one.
     */
    public static function xpToNext(int $level): int
    {
        return 100 * $level + 100;
    }

    /**
     * Works out the level from the total XP. The current value is the XP collected inside the current level,
     * needed is the XP this level takes in total.
     *
     * @return array{level: int, current: int, needed: int}
     */
    public static function fromXp(int $xp): array
    {
        $level = 1;
        $xp = max(0, $xp);

        while ($xp >= self::xpToNext($level)) {
            $xp -= self::xpToNext($level);
            $level++;
        }

        return ['level' => $level, 'current' => $xp, 'needed' => self::xpToNext($level)];
    }
}
