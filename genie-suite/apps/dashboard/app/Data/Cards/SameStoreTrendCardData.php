<?php

namespace App\Data\Cards;

use App\Data\Shared\MetricData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Same-Store Growth Trend's figures, as its page's panel takes them
 * (SameStoreTrendPanel): the growth on the period's default interval, the
 * counted outlets' net sales on the same points, and how many outlets are
 * counted of those selling.
 */
#[TypeScript(location: ['Cards'])]
class SameStoreTrendCardData extends Data
{
    public function __construct(
        public readonly MetricData $metric,
        public readonly MetricData $net,
        public readonly int $outletsCounted,
        public readonly int $outletsSelling,
    ) {}
}
