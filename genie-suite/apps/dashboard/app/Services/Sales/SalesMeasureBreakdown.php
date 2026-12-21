<?php

namespace App\Services\Sales;

use App\Data\Shared\MeasureBreakdownRowData;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Breakdown\BreakdownRows;
use App\Services\Breakdown\MartSums;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;

/**
 * A trading measure split by outlet, channel, order type or category, for the
 * period and its comparison. Each figure reads the same sources as the page's
 * KPI: net sales and orders from the sales mart, gross profit as gross sales
 * less recipe cost. Categories come from the menu mart, whose item sales are
 * the menu's net sales.
 */
class SalesMeasureBreakdown
{
    public function __construct(private readonly MartSums $martSums) {}

    /**
     * @return list<MeasureBreakdownRowData>
     */
    public function for(DashboardFilters $filters, SalesMeasure $measure, BreakdownDimension $dimension): array
    {
        $comparison = $filters->comparison();

        return BreakdownRows::rank(
            $this->figures($filters, $measure, $dimension),
            $comparison === null ? null : $this->figures($comparison, $measure, $dimension),
            $measure->additive(),
        );
    }

    /**
     * @return array<string, array{name: string, value: float, sales?: float}>
     */
    private function figures(DashboardFilters $filters, SalesMeasure $measure, BreakdownDimension $dimension): array
    {
        return match ($measure) {
            SalesMeasure::NetSales => $dimension === BreakdownDimension::Category
                ? $this->map($this->martSums->by(Mart::DailyMenu, $filters, $dimension, ['net' => 'SUM(gross_amount)']), fn (array $s) => $s['net'])
                : $this->map($this->martSums->by(Mart::DailySales, $filters, $dimension, ['net' => 'SUM(net_sales)']), fn (array $s) => $s['net']),
            SalesMeasure::Orders => $this->map(
                $this->martSums->by(Mart::DailySales, $filters, $dimension, ['orders' => 'SUM(total_orders)']),
                fn (array $s) => $s['orders'],
            ),
            SalesMeasure::Aov => $this->map(
                $this->martSums->by(Mart::DailySales, $filters, $dimension, ['net' => 'SUM(net_sales)', 'orders' => 'SUM(total_orders)']),
                fn (array $s) => $s['orders'] > 0 ? $s['net'] / $s['orders'] : 0.0,
                fn (array $s) => $s['orders'] > 0,
            ),
            SalesMeasure::GrossProfit => $this->grossProfit($filters, $dimension),
        };
    }

    /**
     * Gross sales less recipe cost, as on the KPI card. The sales mart has no
     * category, so a category's gross sales are its item sales.
     *
     * @return array<string, array{name: string, value: float, sales: float}>
     */
    private function grossProfit(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $menu = $this->martSums->by(Mart::DailyMenu, $filters, $dimension, ['items' => 'SUM(gross_amount)', 'cost' => 'SUM(ideal_food_cost)']);
        $sales = $dimension === BreakdownDimension::Category
            ? array_map(fn (array $s) => ['name' => $s['name'], 'gross' => $s['items']], $menu)
            : $this->martSums->by(Mart::DailySales, $filters, $dimension, ['gross' => 'SUM(gross_sales)']);

        $figures = [];

        foreach ($sales as $key => $row) {
            $figures[$key] = [
                'name' => $row['name'],
                'value' => $row['gross'] - ($menu[$key]['cost'] ?? 0.0),
                'sales' => $row['gross'],
            ];
        }

        return $figures;
    }

    /**
     * @param  array<string, array<string, float|string>>  $sums
     * @param  callable(array<string, float|string>): float  $value
     * @param  (callable(array<string, float|string>): bool)|null  $keep
     * @return array<string, array{name: string, value: float}>
     */
    private function map(array $sums, callable $value, ?callable $keep = null): array
    {
        $figures = [];

        foreach ($sums as $key => $row) {
            if ($keep === null || $keep($row)) {
                $figures[$key] = ['name' => (string) $row['name'], 'value' => $value($row)];
            }
        }

        return $figures;
    }
}
