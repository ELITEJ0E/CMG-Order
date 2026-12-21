<?php

namespace App\Data\Members;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One band of the Recency Distribution (hi-fi v0.1 `members-at-risk`), as of
 * the end of the period: its members, their share of the banded members,
 * their usual monthly spend, the change in members against the comparison
 * period, and the members by day through the period for its trend.
 */
#[TypeScript(location: ['Members'])]
class RecencyBandData extends Data
{
    public function __construct(
        /** active | lapsing | at_risk | dormant (MemberMeasureBreakdown::BANDS) */
        public readonly string $key,
        public readonly int $members,
        public readonly ?float $sharePct,
        public readonly float $usualMonthlySpend,
        public readonly ?float $changePct,
        /** @var list<float> */
        public readonly array $trend,
    ) {}
}
