<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of Member AOV Uplift Breakdown: a member order's average value, a
 * non-member order's (the row's, or every non-member order in scope for a
 * tier), and the uplift in the period and the comparison; null where either
 * side had no orders.
 */
#[TypeScript(location: ['Rewards'])]
class UpliftRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly float $memberOrderValue,
        public readonly ?float $nonMemberOrderValue,
        public readonly ?float $upliftPct,
        public readonly ?float $previousUpliftPct,
        /** Member net sales, the rows' order. */
        public readonly float $memberNetSales,
    ) {}
}
