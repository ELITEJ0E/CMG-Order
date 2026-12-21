<?php

namespace App\Services\Dashboard\Mart;

use Illuminate\Database\Eloquent\Builder;

/**
 * The date column and date predicate family for a mart. Splitting this from
 * DateWindow (which window) is what lets monthly-by-range and monthly-by-anchor
 * share one grain instead of needing separate abstractions.
 */
enum Grain
{
    case Daily;
    case Hourly;
    case Monthly;
    case Timeless;

    public function dateColumn(): ?string
    {
        return match ($this) {
            self::Daily, self::Hourly => 'business_date',
            self::Monthly => 'month',
            self::Timeless => null,
        };
    }

    public function apply(Builder $query, DateWindow $window): void
    {
        $column = $this->dateColumn();

        if ($column === null || $window->isOpen()) {
            return;
        }

        if ($this === self::Monthly && $window->isAnchored()) {
            $anchor = $window->anchor();
            $query->whereYear($column, $anchor->year)->whereMonth($column, $anchor->month);

            return;
        }

        // Daily/Hourly range, or Monthly-by-range (e.g. SalesMetricsQuery's
        // year-over-year month pivot, the only caller of monthly-by-range today).
        $query->whereBetween($column, [
            $window->start()->toDateString(),
            $window->end()->toDateString(),
        ]);
    }
}
