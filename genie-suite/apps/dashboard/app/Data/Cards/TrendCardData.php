<?php

namespace App\Data\Cards;

use App\Data\Shared\MetricData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A trend card's figures, as its measure page's trend panel takes them:
 * the measure through the period, and the measures its line can be set
 * beside (Compare with), keyed by metric id, in order.
 */
#[TypeScript(location: ['Cards'])]
class TrendCardData extends Data
{
    public function __construct(
        public readonly MetricData $metric,
        /** @var array<string, MetricData> */
        public readonly array $compare = [],
    ) {}
}
