<?php

namespace App\Data\Sales;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One outlet or region on a mix page's "by Outlet" table: its net sales and
 * how they split across the mix's segments, as shares keyed by segment.
 */
#[TypeScript(location: ['Sales'])]
class MixSpreadRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly float $netSales,
        /** @var array<string, float> Each segment's share of the row's net sales, 0–100. */
        public readonly array $shares,
    ) {}
}
