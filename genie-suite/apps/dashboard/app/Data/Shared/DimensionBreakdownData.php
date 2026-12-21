<?php

namespace App\Data\Shared;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Rank-bar breakdown row shared by every "net sales by <dimension>" panel —
 * channel, order type, payment method, customer segment, and inventory
 * category. dimensionKey carries the raw grouping value (e.g. the
 * mart's channel code); label is the display name shown in the UI.
 */
#[TypeScript(location: ['Shared'])]
class DimensionBreakdownData extends Data
{
    public function __construct(
        public readonly string $dimensionKey,
        public readonly string $label,
        public readonly float $netSales,
        public readonly int $orders,
        public readonly float $sharePct,
    ) {}
}
