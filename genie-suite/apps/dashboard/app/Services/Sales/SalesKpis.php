<?php

namespace App\Services\Sales;

use App\Data\Shared\MetricData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\TrendSeries;
use App\Services\Menu\MenuOverviewQuery;

/**
 * The trading measures shared by My Dashboard, Sales and Outlet Details: net
 * sales, orders, AOV, gross profit and gross margin, each with the comparison
 * period and the series behind its spark line and trend (TrendSeries).
 */
class SalesKpis
{
    public function __construct(
        private readonly SalesMetricsQuery $salesMetricsQuery,
        private readonly MenuOverviewQuery $menuOverviewQuery,
        private readonly TrendSeries $trendSeries,
    ) {}

    /**
     * @return array{netSales: MetricData, orders: MetricData, aov: MetricData, grossProfit: MetricData, grossMargin: MetricData}
     */
    public function for(DashboardFilters $filters): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->load($filters));
    }

    private function load(DashboardFilters $filters): array
    {
        $summary = $this->salesMetricsQuery->summary($filters);
        $comparison = $filters->comparison();
        $hasComparison = $comparison !== null;

        $profit = $this->menuOverviewQuery->profit($filters);
        $previousProfit = $hasComparison ? $this->menuOverviewQuery->profit($comparison) : null;

        $points = $this->trendSeries->points($filters, Mart::DailySales, Mart::DailyMenu);
        $sales = $this->trendSeries->sums($points, Mart::DailySales, $filters, [
            'net' => 'COALESCE(SUM(net_sales), 0)',
            'orders' => 'COALESCE(SUM(total_orders), 0)',
            'gross' => 'COALESCE(SUM(gross_sales), 0)',
        ]);
        $cost = $this->trendSeries->sums($points, Mart::DailyMenu, $filters, [
            'cost' => 'COALESCE(SUM(ideal_food_cost), 0)',
        ]);

        $aov = fn (array $sums) => TrendSeries::combine(
            [$sums['net'], $sums['orders']],
            fn (float $net, float $orders) => $orders > 0 ? $net / $orders : 0.0,
        );
        $grossProfit = fn (array $sums, array $costs) => TrendSeries::combine(
            [$sums['gross'], $costs['cost']],
            fn (float $gross, float $cost) => $gross - $cost,
        );

        $series = fn (array $current, ?array $previous, float|int|null $value, float|int|null $previousValue) => $points->metric(
            $value,
            $hasComparison ? $previousValue : null,
            $current,
            $previous,
        );

        return [
            'netSales' => $series($sales['current']['net'], $sales['previous']['net'] ?? null, $summary->net, $summary->trends['net']['previousValue']),
            'orders' => $series($sales['current']['orders'], $sales['previous']['orders'] ?? null, $summary->orders, $summary->trends['orders']['previousValue']),
            'aov' => $series(
                $aov($sales['current']),
                $sales['previous'] === null ? null : $aov($sales['previous']),
                $summary->aov,
                $summary->trends['aov']['previousValue'],
            ),
            'grossProfit' => $series(
                $grossProfit($sales['current'], $cost['current']),
                $sales['previous'] === null ? null : $grossProfit($sales['previous'], $cost['previous'] ?? ['cost' => []]),
                $profit['grossProfit'],
                $previousProfit['grossProfit'] ?? null,
            ),
            'grossMargin' => MetricData::of(
                $profit['grossMarginPct'],
                $previousProfit['grossMarginPct'] ?? null,
            ),
        ];
    }

    /**
     * Every order, a point a day whatever the period: to set beside a
     * Members measure, whose trend is daily (HITL 34 b).
     */
    public function dailyOrders(DashboardFilters $filters): MetricData
    {
        $points = $this->trendSeries->daily($filters);
        $sums = $this->trendSeries->sums($points, Mart::DailySales, $filters, [
            'orders' => 'COALESCE(SUM(total_orders), 0)',
        ]);
        $previous = $sums['previous']['orders'] ?? null;

        return $points->metric(
            array_sum($sums['current']['orders']),
            $previous === null ? null : array_sum($previous),
            $sums['current']['orders'],
            $previous,
        );
    }
}
