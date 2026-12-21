<?php

namespace App\Data\Shared;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of a measure page's breakdown (hi-fi v0.1 "Net Sales Breakdown"):
 * the measure for one outlet, channel, order type or category, against the
 * comparison period. `sharePct` is the row's part of what the page counts
 * (net sales, orders), null for a measure that does not add up, such as AOV;
 * `marginPct` is gross profit as a share of the row's sales, on the gross
 * profit page only. On the average selling price page, `priceEffect` and
 * `mixEffect` are the row's part of the change in the average: its own price
 * moving, and its share of units moving against the average before.
 */
#[TypeScript(location: ['Shared'])]
class MeasureBreakdownRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly float $value,
        public readonly ?float $previous,
        public readonly ?float $changePct,
        public readonly ?float $sharePct,
        public readonly ?float $marginPct,
        public readonly ?float $priceEffect = null,
        public readonly ?float $mixEffect = null,
    ) {}
}
