<?php

namespace App\Data\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Menu Item Details' Item Line (IA v0.3): the item, where it sits in the menu,
 * its item type (its item_class: Food, Beverage, Dessert or Merchandise) and
 * its list price, the first price tier when it has several.
 */
#[TypeScript(location: ['Menu'])]
class MenuItemData extends Data
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $category,
        public readonly string $subcategory,
        public readonly ?string $itemType,
        public readonly ?float $listPrice,
    ) {}
}
