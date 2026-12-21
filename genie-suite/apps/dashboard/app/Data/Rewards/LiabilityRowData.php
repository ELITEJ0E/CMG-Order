<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of Points Outstanding Breakdown, a tier: the points its members
 * hold unredeemed as of the end of the period, at their value, that value's
 * share of all, and the value as of the end of the comparison (null when
 * the tier held none then).
 */
#[TypeScript(location: ['Rewards'])]
class LiabilityRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly float $value,
        public readonly float $sharePct,
        public readonly int $points,
        public readonly ?float $previousValue,
    ) {}
}
