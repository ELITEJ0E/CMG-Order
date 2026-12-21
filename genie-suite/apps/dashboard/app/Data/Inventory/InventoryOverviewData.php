<?php

namespace App\Data\Inventory;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript(location: ['Inventory'])]
class InventoryOverviewData extends Data
{
    public function __construct(
        public readonly float $totalValue,
        public readonly float $stockOnHand,
        public readonly int $outOfStockCount,
    ) {}
}
