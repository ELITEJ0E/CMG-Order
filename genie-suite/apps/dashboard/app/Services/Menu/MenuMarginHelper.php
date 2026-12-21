<?php

namespace App\Services\Menu;

/**
 * Shared margin math for menu queries — keeps current vs compare in percentage points.
 */
final class MenuMarginHelper
{
    public static function marginPct(float $gross, ?float $grossProfit): ?float
    {
        if ($grossProfit === null || $gross <= 0) {
            return null;
        }

        return ($grossProfit / $gross) * 100;
    }

    public static function marginDeltaPp(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return round($current - $previous, 2);
    }
}
