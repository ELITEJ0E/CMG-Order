<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An outlet opened in the 12 months to the period's end (hi-fi v0.1 "New
 * Outlets"): when it opened, its net sales per week in the period against a
 * mature outlet's, the change from the comparison period, and its net sales
 * in each full week since it opened.
 */
#[TypeScript(location: ['Outlets'])]
class NewOutletRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        /** Y-m-d */
        public readonly string $opened,
        public readonly int $weeksOpen,
        public readonly ?float $netSalesPerWeek,
        public readonly ?float $vsMaturePct,
        public readonly ?float $changePct,
        /** @var list<float> Net sales in week 1, 2, … since opening. */
        public readonly array $weekly,
    ) {}
}
