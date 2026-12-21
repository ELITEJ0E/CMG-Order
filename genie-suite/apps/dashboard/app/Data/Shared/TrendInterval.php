<?php

namespace App\Data\Shared;

use Illuminate\Support\Carbon;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How much of the period each point of a trend or spark line covers: the
 * hi-fi v1.2 interval rule (`defView`) picks it from the period's length.
 */
#[TypeScript(location: ['Shared'])]
enum TrendInterval: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';

    /**
     * The interval a period of `$days` days draws in: one day by the hour, up
     * to 31 days by the day, up to 98 by the week, up to 731 by the month,
     * longer by the year.
     */
    public static function forDays(int $days): self
    {
        return match (true) {
            $days <= 1 => self::Hour,
            $days <= 31 => self::Day,
            $days <= 98 => self::Week,
            $days <= 731 => self::Month,
            default => self::Year,
        };
    }

    /**
     * The intervals a chart with an interval dropdown offers for a period
     * (hi-fi v1.2 Same-Store Growth Trend, `views`), in order: by the hour a
     * single day; by the day and the week up to a year (from 2 and 14 days);
     * by the month from 56 days to 36 calendar months; by the year past a
     * year that spans two calendar years. Too few or too many points are
     * left out.
     *
     * @return list<self>
     */
    public static function offeredFor(Carbon $start, Carbon $end): array
    {
        $first = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        $days = (int) round($first->diffInDays($last)) + 1;
        $months = ($last->year - $first->year) * 12 + $last->month - $first->month + 1;
        $years = $last->year - $first->year + 1;

        return array_values(array_filter([
            $days === 1 ? self::Hour : null,
            $days >= 2 && $days <= 366 ? self::Day : null,
            $days >= 14 && $days <= 366 ? self::Week : null,
            $days >= 56 && $months <= 36 ? self::Month : null,
            $days > 366 && $years >= 2 ? self::Year : null,
        ]));
    }
}
