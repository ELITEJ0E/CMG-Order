<?php

namespace App\Services\Menu;

use App\Data\Shared\MeasureBreakdownRowData;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Breakdown\BreakdownRows;
use App\Services\Breakdown\MartSums;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;

/**
 * A menu measure split by category or item, for the period and its
 * comparison, from the same menu mart rows as the Menu KPI cards: menu items
 * only, merchandise left out. Each row's share is of what the measure is
 * averaged over: food cost over net sales, a price or a unit cost over units.
 *
 * The average selling price moves when items' prices move and when the mix
 * of units moves between cheaper and dearer items. Each row carries its part
 * of each: the price effect, its share of units now times its price change;
 * the mix effect, its change in share of units times how far its price stood
 * from the average before. Over the rows sold in both periods, the two add up
 * to the average's change.
 */
class MenuMeasureBreakdown
{
    private const AGGREGATES = [
        'sales' => 'SUM(gross_amount)',
        'cost' => 'SUM(ideal_food_cost)',
        'units' => 'SUM(quantity)',
    ];

    public function __construct(private readonly MartSums $martSums) {}

    /**
     * @return list<MeasureBreakdownRowData>
     */
    public function for(DashboardFilters $filters, MenuMeasure $measure, BreakdownDimension $dimension): array
    {
        $comparison = $filters->comparison();
        $current = $this->figures($filters, $measure, $dimension);
        $previous = $comparison === null ? null : $this->figures($comparison, $measure, $dimension);

        if ($measure === MenuMeasure::AverageSellingPrice && $previous !== null) {
            $current = self::withPriceAndMixEffects($current, $previous);
        }

        return BreakdownRows::rank(
            $current,
            $previous,
            additive: false,
            by: $measure === MenuMeasure::AverageSellingPrice ? 'weight' : 'value',
        );
    }

    /**
     * Each row's measure, weighted by what it is averaged over. A row with
     * nothing to divide by has no measure, so it is left out.
     *
     * @return array<string, array{name: string, value: float, weight: float}>
     */
    private function figures(DashboardFilters $filters, MenuMeasure $measure, BreakdownDimension $dimension): array
    {
        $sums = $this->martSums->by(Mart::DailyMenu, $filters, $dimension, self::AGGREGATES, MenuLedgerQuery::menuItemsOnly(...));
        [$of, $per, $scale] = match ($measure) {
            MenuMeasure::FoodCost => ['cost', 'sales', 100.0],
            MenuMeasure::AverageSellingPrice => ['sales', 'units', 1.0],
            MenuMeasure::RecipeCostPerUnit, MenuMeasure::UnitsSold => ['cost', 'units', 1.0],
        };

        $figures = [];

        foreach ($sums as $key => $row) {
            if ($row[$per] > 0) {
                $figures[(string) $key] = [
                    'name' => (string) $row['name'],
                    'value' => ($row[$of] / $row[$per]) * $scale,
                    'weight' => (float) $row[$per],
                ];
            }
        }

        return $figures;
    }

    /**
     * @param  array<string, array{name: string, value: float, weight: float}>  $current
     * @param  array<string, array{name: string, value: float, weight: float}>  $previous
     * @return array<string, array{name: string, value: float, weight: float, priceEffect: float|null, mixEffect: float|null}>
     */
    private static function withPriceAndMixEffects(array $current, array $previous): array
    {
        $unitsNow = array_sum(array_column($current, 'weight'));
        $unitsBefore = array_sum(array_column($previous, 'weight'));
        $averageBefore = $unitsBefore > 0
            ? array_sum(array_map(fn (array $row) => $row['value'] * $row['weight'], $previous)) / $unitsBefore
            : null;

        foreach ($current as $key => $row) {
            $before = $previous[$key] ?? null;
            $known = $before !== null && $averageBefore !== null && $unitsNow > 0;
            $shareNow = $unitsNow > 0 ? $row['weight'] / $unitsNow : 0.0;

            $current[$key]['priceEffect'] = $known ? $shareNow * ($row['value'] - $before['value']) : null;
            $current[$key]['mixEffect'] = $known
                ? ($shareNow - $before['weight'] / $unitsBefore) * ($before['value'] - $averageBefore)
                : null;
        }

        return $current;
    }
}
