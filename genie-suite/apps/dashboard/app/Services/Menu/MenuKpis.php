<?php

namespace App\Services\Menu;

use App\Data\Shared\MetricData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\TrendSeries;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Menu module's own measures (IA v0.3 Menu KPI cards): food cost, average
 * selling price, recipe cost per unit and units sold; and one item's units,
 * net sales, gross margin and gross profit (Menu Item Details). Each comes
 * with the comparison period and the series behind its spark line and trend
 * (TrendSeries). Menu items only, merchandise left out, as on the ledger; net sales
 * here are item sales before order-level discounts.
 */
class MenuKpis
{
    private const AGGREGATES = [
        'sales' => 'COALESCE(SUM(gross_amount), 0)',
        'cost' => 'COALESCE(SUM(ideal_food_cost), 0)',
        'profit' => 'COALESCE(SUM(gross_profit), 0)',
        'units' => 'COALESCE(SUM(quantity), 0)',
    ];

    public function __construct(private readonly TrendSeries $trendSeries) {}

    /**
     * @return array{foodCost: MetricData, avgSellingPrice: MetricData, recipeCostPerUnit: MetricData, unitsSold: MetricData}
     */
    public function for(DashboardFilters $filters): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->load($filters));
    }

    private function load(DashboardFilters $filters): array
    {
        $measure = $this->measures($filters, MenuLedgerQuery::menuItemsOnly(...));

        return [
            'foodCost' => $measure('cost', 'sales', 100),
            'avgSellingPrice' => $measure('sales', 'units'),
            'recipeCostPerUnit' => $measure('cost', 'units'),
            'unitsSold' => $measure('units'),
        ];
    }

    /**
     * @return array{unitsSold: MetricData, netSales: MetricData, grossMargin: MetricData, grossProfit: MetricData}
     */
    public function forItem(DashboardFilters $filters, string $productCode): array
    {
        $measure = $this->measures($filters, fn (Builder $query) => $query->where('product_id', $productCode));

        return [
            'unitsSold' => $measure('units'),
            'netSales' => $measure('sales'),
            'grossMargin' => $measure('profit', 'sales', 100),
            'grossProfit' => $measure('profit'),
        ];
    }

    /**
     * A builder for measures over the scoped rows: a sum, or a ratio of two
     * sums, for the period, its comparison and point by point.
     *
     * @param  Closure(Builder): mixed  $scope
     * @return Closure(string, ?string=, float=): MetricData
     */
    private function measures(DashboardFilters $filters, Closure $scope): Closure
    {
        $points = $this->trendSeries->points($filters, Mart::DailyMenu);
        $sums = $this->trendSeries->sums($points, Mart::DailyMenu, $filters, self::AGGREGATES, $scope);
        $current = $sums['current'];
        $previous = $sums['previous'];

        return function (string $of, ?string $per = null, float $scale = 1.0) use ($points, $current, $previous): MetricData {
            $total = fn (array $maps) => self::ratio(
                array_sum($maps[$of]),
                $per === null ? null : array_sum($maps[$per]),
                $scale,
            );
            $byPoint = fn (array $maps) => $per === null
                ? $maps[$of]
                : TrendSeries::combine([$maps[$of], $maps[$per]], fn (float $a, float $b) => self::ratio($a, $b, $scale) ?? 0.0);

            return $points->metric(
                $total($current),
                $previous === null ? null : $total($previous),
                $byPoint($current),
                $previous === null ? null : $byPoint($previous),
            );
        };
    }

    /** A sum, or a sum over another; null when there is nothing to divide by. */
    private static function ratio(float $of, ?float $per, float $scale): ?float
    {
        if ($per === null) {
            return $of * $scale;
        }

        return $per > 0 ? ($of / $per) * $scale : null;
    }
}
