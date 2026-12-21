<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Net sales growth of the outlets in scope that are mature (open at least 12
 * months) and sold in both the period and its comparison (IA v0.3 Outlets'
 * Same-Store Growth line). The change is null when no outlet qualifies.
 */
#[TypeScript(location: ['Outlets'])]
class SameStoreGrowthData extends Data
{
    public function __construct(
        public readonly ?float $changePct,
        public readonly int $outletCount,
    ) {}

    /**
     * @param  array{sameStoreGrowth: float|null, sameStoreComparableOutletCount: int}  $performance  SalesMetricsQuery::outletPerformance()
     */
    public static function fromPerformance(array $performance): self
    {
        return new self(
            changePct: $performance['sameStoreGrowth'],
            outletCount: $performance['sameStoreComparableOutletCount'],
        );
    }
}
