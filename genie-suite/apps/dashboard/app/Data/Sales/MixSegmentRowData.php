<?php

namespace App\Data\Sales;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One segment of a mix page (hi-fi v0.1 Channels, Order Types, Dayparts,
 * Payment Methods): its net sales, share, orders and AOV, the change in its
 * net sales against the comparison period, and its share of net sales day
 * by day or week by week. A channel adds its gross profit and margin; a
 * channel or an order type names its busiest daypart, a daypart its top
 * order type (`top`). Null where the period has no comparison or the mart
 * has no such figure.
 */
#[TypeScript(location: ['Sales'])]
class MixSegmentRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly float $netSales,
        public readonly ?float $previousNetSales,
        public readonly ?float $changePct,
        public readonly float $sharePct,
        public readonly ?float $previousSharePct,
        public readonly int $orders,
        public readonly ?float $aov,
        public readonly ?float $grossProfit,
        public readonly ?float $grossMarginPct,
        public readonly ?string $top,
        /** @var list<MixSharePointData> */
        public readonly array $sharePoints,
    ) {}
}
