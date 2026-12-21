<?php

namespace App\Data\Sales;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A mix segment's share of net sales over one stretch of the period: a day,
 * or a week of a longer period (`start` to `end`, inclusive, Y-m-d).
 */
#[TypeScript(location: ['Sales'])]
class MixSharePointData extends Data
{
    public function __construct(
        public readonly string $start,
        public readonly string $end,
        public readonly float $sharePct,
    ) {}
}
