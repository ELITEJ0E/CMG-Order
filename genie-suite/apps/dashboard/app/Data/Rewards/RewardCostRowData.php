<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of Reward Cost Breakdown: the points members redeemed there, their
 * value, the members' net sales, and the value as a share of those sales in
 * the period and the comparison (null without member sales).
 */
#[TypeScript(location: ['Rewards'])]
class RewardCostRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly int $pointsRedeemed,
        public readonly float $rewardValue,
        public readonly float $memberNetSales,
        public readonly ?float $costPct,
        public readonly ?float $previousCostPct,
    ) {}
}
