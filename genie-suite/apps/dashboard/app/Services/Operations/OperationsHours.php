<?php

namespace App\Services\Operations;

use App\Data\Operations\HourFigureData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;

/**
 * A time measure through the day over the period (hi-fi v0.1 "By Hour" and
 * "Weekday and Hour"): the average in each hour, and in each hour of each
 * weekday, from the order lifecycle mart. Hours without a timed order are
 * left out.
 */
class OperationsHours
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * @return array{byHour: list<HourFigureData>, byWeekdayHour: list<HourFigureData>}
     */
    public function for(DashboardFilters $filters, OperationsMeasure $measure): array
    {
        $column = $measure->lifecycleColumn();

        if ($column === null) {
            return ['byHour' => [], 'byWeekdayHour' => []];
        }

        return [
            'byHour' => $this->figures($filters, $column, false),
            'byWeekdayHour' => $this->figures($filters, $column, true),
        ];
    }

    /**
     * @return list<HourFigureData>
     */
    private function figures(DashboardFilters $filters, string $column, bool $byWeekday): array
    {
        $weekday = $byWeekday ? 'CAST(EXTRACT(ISODOW FROM business_date) AS integer)' : 'NULL';
        $groups = $byWeekday ? ['weekday', 'hour'] : ['hour'];

        return $this->martQuery->builder(Mart::HourlyOrderLifecycle, $filters)
            ->selectRaw("{$weekday} as weekday, hour, SUM({$column}_seconds_sum) as seconds, SUM({$column}_order_count) as orders")
            ->groupByRaw(implode(', ', $groups))
            ->havingRaw("SUM({$column}_order_count) > 0")
            ->orderByRaw(implode(', ', $groups))
            ->toBase()
            ->get()
            ->map(fn (object $row) => new HourFigureData(
                weekday: $row->weekday === null ? null : (int) $row->weekday,
                hour: (int) $row->hour,
                value: (float) $row->seconds / (int) $row->orders,
                orders: (int) $row->orders,
            ))
            ->all();
    }
}
