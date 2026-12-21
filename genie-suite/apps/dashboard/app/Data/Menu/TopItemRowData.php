<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One of the period's top items by units (hi-fi v0.1 "Top 10 Items' Share
 * Breakdown", Items): its rank, units and share of the menu's units, and its
 * rank by units in the comparison period, null when it did not sell then.
 */
#[TypeScript(location: ['Menu'])]
class TopItemRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $category,
        public readonly string $subcategory,
        public readonly int $rank,
        public readonly int $units,
        public readonly float $sharePct,
        public readonly ?int $previousRank,
    ) {}
}
