<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * My Dashboard's Outlet Ranking on one measure (hi-fi v0.1): the best and the
 * worst outlets of the `count` ranked, both highest first, so the two lists
 * read as one ranking with its middle left out. They never share an outlet.
 */
#[TypeScript(location: ['Outlets'])]
class OutletRankingData extends Data
{
    public function __construct(
        public readonly int $count,
        /** @var list<OutletRankEntryData> */
        public readonly array $top,
        /** @var list<OutletRankEntryData> */
        public readonly array $bottom,
    ) {}
}
