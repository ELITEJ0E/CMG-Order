<?php

namespace App\Data\Rewards;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One month of a monthly trend line: the month (Y-m) and its figure. */
#[TypeScript(location: ['Rewards'])]
class MonthPointData extends Data
{
    public function __construct(
        public readonly string $month,
        public readonly float $value,
    ) {}
}
