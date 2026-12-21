<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Menu Engineering for the period: every item sold, and where the whole menu
 * and each category split popular from not and profitable from not.
 */
#[TypeScript(location: ['Menu'])]
class MenuEngineeringData extends Data
{
    /**
     * @param  list<MenuEngineeringItemData>  $items  most gross profit first
     * @param  array<string, MenuEngineeringThresholdData>  $categories  by category name
     */
    public function __construct(
        public readonly array $items,
        public readonly ?MenuEngineeringThresholdData $menu,
        public readonly array $categories,
    ) {}
}
