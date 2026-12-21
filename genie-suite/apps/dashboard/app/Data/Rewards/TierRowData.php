<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of Rewards' Members by Tier: the tier's members as of the end of the
 * period and their share of all members holding a tier, the tier's share of
 * member net sales in the period (null when members made no sales), and the
 * value of the points its members redeemed, with that value's share of the
 * tier's sales (null when the tier made no sales).
 */
#[TypeScript(location: ['Rewards'])]
class TierRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly int $members,
        public readonly float $baseSharePct,
        public readonly ?float $salesSharePct,
        public readonly float $rewardCost,
        public readonly ?float $rewardCostPct,
    ) {}
}
