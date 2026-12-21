<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of Member Sales Share Breakdown: the row's member net sales, their
 * share of all member net sales, and the members' share of the row's net
 * sales (of all net sales in scope, for a tier) in the period and the
 * comparison (null when it had none).
 */
#[TypeScript(location: ['Rewards'])]
class SalesShareRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly float $memberNetSales,
        public readonly float $sharePct,
        public readonly ?float $ratePct,
        public readonly ?float $previousRatePct,
    ) {}
}
