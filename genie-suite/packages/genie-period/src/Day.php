<?php

namespace Genie\Period;

use Carbon\CarbonImmutable;

/**
 * A `YYYY-MM-DD` date as midnight in UTC, so day counts and shifts are exact whatever the app's timezone: the dates
 * this package reads and writes are calendar days, never instants.
 *
 * @internal
 */
final class Day
{
    public static function of(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC')->startOfDay();
    }

    /** The day `$value` names, or null when it is not one: 2026-02-31 and 2026-7-1 are not. */
    public static function strict(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');

        return $day !== null && $day->toDateString() === $value ? $day : null;
    }
}
