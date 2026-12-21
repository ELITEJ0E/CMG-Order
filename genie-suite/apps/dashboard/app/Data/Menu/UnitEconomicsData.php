<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Menu Item Details' Profit per Unit and Food Cost block (IA v0.3): what one
 * unit sold for on average, less its recipe cost, is its profit; recipe cost
 * over price is its food cost. All null when nothing was sold.
 */
#[TypeScript(location: ['Menu'])]
class UnitEconomicsData extends Data
{
    public function __construct(
        public readonly ?float $price,
        public readonly ?float $recipeCost,
        public readonly ?float $profit,
        public readonly ?float $foodCostPct,
    ) {}

    public static function of(float $sales, float $cost, int $units): self
    {
        if ($units <= 0) {
            return new self(price: null, recipeCost: null, profit: null, foodCostPct: null);
        }

        $price = $sales / $units;
        $recipeCost = $cost / $units;

        return new self(
            price: $price,
            recipeCost: $recipeCost,
            profit: $price - $recipeCost,
            foodCostPct: $sales > 0 ? ($cost / $sales) * 100 : null,
        );
    }
}
