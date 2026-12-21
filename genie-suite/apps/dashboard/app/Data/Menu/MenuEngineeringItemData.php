<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An item in Menu Engineering (hi-fi v0.1 `margin`): its units, gross profit
 * and gross profit per unit, the change in its gross profit, and its place
 * against the whole menu and within its category.
 */
#[TypeScript(location: ['Menu'])]
class MenuEngineeringItemData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $category,
        public readonly string $subcategory,
        public readonly int $units,
        public readonly float $grossProfit,
        public readonly float $profitPerUnit,
        public readonly ?float $grossProfitChangePct,
        public readonly MenuEngineeringPlacementData $menu,
        public readonly MenuEngineeringPlacementData $inCategory,
    ) {}
}
