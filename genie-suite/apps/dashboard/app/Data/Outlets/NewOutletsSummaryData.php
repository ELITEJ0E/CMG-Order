<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * New Outlet Performance's card (hi-fi v0.1 `growth`): how many outlets
 * opened in the 12 months to the period's end, and their net sales per week
 * against the median mature outlet's, averaged over those with a figure.
 */
#[TypeScript(location: ['Outlets'])]
class NewOutletsSummaryData extends Data
{
    public function __construct(
        public readonly int $count,
        public readonly ?float $vsMaturePct,
    ) {}
}
