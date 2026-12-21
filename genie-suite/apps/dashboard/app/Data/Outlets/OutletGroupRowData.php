<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One region on a Growth page's breakdown: how many outlets it counts, its
 * figure for the period and the comparison period (net sales, or net sales
 * per outlet), and the change between them.
 */
#[TypeScript(location: ['Outlets'])]
class OutletGroupRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly int $outletCount,
        public readonly float $current,
        public readonly ?float $previous,
        public readonly ?float $changePct,
    ) {}
}
