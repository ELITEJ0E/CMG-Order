<?php

namespace App\Data\Sales;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Period sales totals with their comparison trends (SalesMetricsQuery::summary()).
 */
#[TypeScript(location: ['Sales'])]
class SalesMetricsSummaryData extends Data
{
    public function __construct(
        public readonly float $gross,
        public readonly float $collected,
        public readonly float $net,
        public readonly int $orders,
        public readonly float $aov,
        public readonly float $discounts,
        /**
         * @var array<string, array{previousValue: float|null, contextKind: string}>
         */
        public readonly array $trends,
    ) {}
}
