<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An item's place in Menu Engineering against one set of items (the whole
 * menu, or its category): its share of their units and its quadrant.
 */
#[TypeScript(location: ['Menu'])]
class MenuEngineeringPlacementData extends Data
{
    public function __construct(
        public readonly float $unitSharePct,
        public readonly MenuQuadrant $quadrant,
    ) {}
}
