<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An outlet in the Top 10 Items' Share breakdown (hi-fi v0.1, Outlets): the
 * units it sold of the period's top items, and their share of its units; the
 * same share in the comparison period, of that period's top items, null when
 * the outlet sold nothing then.
 */
#[TypeScript(location: ['Menu'])]
class TopItemsOutletRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly int $topUnits,
        public readonly float $sharePct,
        public readonly ?float $previousSharePct,
    ) {}
}
