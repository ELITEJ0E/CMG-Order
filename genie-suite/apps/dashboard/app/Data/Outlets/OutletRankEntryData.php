<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One outlet in an Outlet Ranking: its id (to open its slide-in), its name
 * and the figure it is ranked on.
 */
#[TypeScript(location: ['Outlets'])]
class OutletRankEntryData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly float $value,
    ) {}
}
