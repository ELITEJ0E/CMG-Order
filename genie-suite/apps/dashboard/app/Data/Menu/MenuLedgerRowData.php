<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One line of the menu ledger: an item, a sub-category or a category, with its
 * sales for the period and the comparison. Every Menu table (rankings and All
 * Items' three views) and My Dashboard's Commercial Breakdown read this one
 * shape, so their figures agree.
 *
 * Net sales here are gross item sales (the menu mart has no discount split).
 * Shares are of the whole menu in scope; changes are relative, and null when
 * there is no comparison or the comparison figure is zero.
 */
#[TypeScript(location: ['Menu'])]
class MenuLedgerRowData extends Data
{
    public function __construct(
        /** The item code, the category's name, or a sub-category's [category, sub-category] as JSON. */
        public readonly string $key,
        public readonly string $name,
        public readonly ?string $category,
        public readonly ?string $subcategory,
        /** The item's item_class (Food, Beverage, Dessert, Merchandise); null on a group row or when unset. */
        public readonly ?string $itemType,
        /** Items sold in the period; null on an item row. */
        public readonly ?int $itemCount,
        public readonly int $units,
        public readonly float $netSales,
        public readonly float $grossProfit,
        public readonly ?float $grossMarginPct,
        public readonly float $unitSharePct,
        public readonly float $salesSharePct,
        public readonly float $profitSharePct,
        public readonly ?float $previousNetSales,
        public readonly ?float $previousGrossProfit,
        public readonly ?float $changePct,
        public readonly ?float $grossProfitChangePct,
    ) {}
}
