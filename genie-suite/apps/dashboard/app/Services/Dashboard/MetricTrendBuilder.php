<?php

namespace App\Services\Dashboard;

/**
 * Carries only what a trend needs to be recomputed at the Vue leaf:
 * the previous-period raw value and what kind of delta note (if any) applies.
 * Percentage/context strings are formatted client-side via
 * resources/js/types/dashboard.ts::resolveTrendDelta — this class never
 * formats a display string, so there is exactly one place (format.ts) that
 * decides what a trend looks like on screen.
 */
final class MetricTrendBuilder
{
    /**
     * @return array{previousValue: float, contextKind: string}
     */
    public static function build(float $previous, string $contextKind): array
    {
        return [
            'previousValue' => $previous,
            'contextKind' => $contextKind,
        ];
    }

    /** @return array{previousValue: float, contextKind: string} */
    public static function buildCurrencyTrend(float $previous): array
    {
        return self::build($previous, 'currency');
    }

    /**
     * Percentage-of-something metric (margin, rate, penetration, …). The Vue
     * leaf reports this delta as percentage points (`+2.4pp`), not a
     * relative % of the rate itself — a bug fixed once already under the
     * pre-raw-numerics trend format and re-fixed here via a dedicated
     * contextKind (see dashboard.ts::computeTrendDelta).
     *
     * @return array{previousValue: float, contextKind: string}
     */
    public static function buildPercentagePointTrend(float $previous): array
    {
        return self::build($previous, 'percentage-point');
    }

    /** @return array{previousValue: float, contextKind: string} */
    public static function buildCountTrend(float $previous): array
    {
        return self::build($previous, 'count');
    }

    /** @return array{previousValue: float, contextKind: string} */
    public static function buildPointsTrend(float $previous): array
    {
        return self::build($previous, 'points');
    }

    /**
     * @return array{previousValue: null, contextKind: string}
     */
    public static function empty(): array
    {
        return [
            'previousValue' => null,
            'contextKind' => 'none',
        ];
    }
}
