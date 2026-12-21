<?php

namespace App\Services\Menu;

use App\Services\Breakdown\BreakdownDimension;

/**
 * The menu measures with a page of their own (hi-fi v0.1 `food-cost`,
 * `average-selling-price`, `units-sold`; and recipe cost per unit, the fourth
 * Menu KPI card), by their address under /menu.
 */
enum MenuMeasure: string
{
    case FoodCost = 'food-cost';
    case AverageSellingPrice = 'average-selling-price';
    case RecipeCostPerUnit = 'recipe-cost-per-unit';
    case UnitsSold = 'units-sold';

    /** The measure's id in `MenuKpis` and the frontend's measure registry. */
    public function metricId(): string
    {
        return match ($this) {
            self::FoodCost => 'foodCost',
            self::AverageSellingPrice => 'avgSellingPrice',
            self::RecipeCostPerUnit => 'recipeCostPerUnit',
            self::UnitsSold => 'unitsSold',
        };
    }

    /**
     * The breakdown's segments, in order. Units sold is a trend only, as in
     * the prototype.
     *
     * @return list<BreakdownDimension>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::UnitsSold => [],
            default => [BreakdownDimension::Category, BreakdownDimension::Item],
        };
    }

    /** True when less is better: a cost. */
    public function lowerIsBetter(): bool
    {
        return $this === self::FoodCost || $this === self::RecipeCostPerUnit;
    }
}
