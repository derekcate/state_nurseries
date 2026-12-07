<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Nursery seasons run from summer to spring: stores open between July and
 * October and ship through the following spring. "2026-27" covers July 2026
 * to June 2027.
 */
class Season
{
    public static function current(?CarbonInterface $date = null): string
    {
        $date ??= now();
        $start = $date->month >= 7 ? $date->year : $date->year - 1;

        return sprintf('%d-%02d', $start, ($start + 1) % 100);
    }

    public static function isValid(string $season): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $season, $m)) {
            return false;
        }

        return (int) $m[2] === ((int) $m[1] + 1) % 100;
    }
}
