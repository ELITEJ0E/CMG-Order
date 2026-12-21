<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An item in My Dashboard's Movers (hi-fi v0.1): its units and its share of
 * the menu's units, how far that share moved against the comparison period in
 * points, and the change in its units.
 */
#[TypeScript(location: ['Menu'])]
class MenuMoverRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $category,
        public readonly string $subcategory,
        public readonly int $units,
        public readonly float $unitSharePct,
        public readonly float $unitShareChangePts,
        public readonly ?float $unitsChangePct,
    ) {}
}
