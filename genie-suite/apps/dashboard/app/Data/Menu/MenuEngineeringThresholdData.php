<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where Menu Engineering splits one set of items: popular from a share of
 * units of 70% of an equal share, profitable from their average gross profit
 * per unit.
 */
#[TypeScript(location: ['Menu'])]
class MenuEngineeringThresholdData extends Data
{
    public function __construct(
        public readonly int $itemCount,
        public readonly float $unitSharePct,
        public readonly float $profitPerUnit,
    ) {}
}
