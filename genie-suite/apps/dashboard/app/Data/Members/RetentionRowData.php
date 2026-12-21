<?php

namespace App\Data\Members;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of Member Retention Rate's breakdown, as of the end of the period:
 * the members Active a year before, how many of them are Active now, the
 * rate, and the comparison period's rate for the change in points.
 */
#[TypeScript(location: ['Members'])]
class RetentionRowData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly int $membersYearAgo,
        public readonly int $stillActive,
        public readonly float $ratePct,
        public readonly ?float $previousRatePct,
    ) {}
}
