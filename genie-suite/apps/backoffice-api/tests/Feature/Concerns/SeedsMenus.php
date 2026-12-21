<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Models\Business;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemTierPrice;
use App\Models\MenuTier;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Store;

/**
 * A business's stores and its menu for tier 1, as the portal sets them up.
 */
trait SeedsMenus
{
    /**
     * A store at tier 1, with SST and a service charge by default.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function store(Business $business, string $id, array $attributes = []): Store
    {
        return Store::query()->forceCreate($attributes + [
            'business_id' => $business->id, 'store_id' => $id, 'code' => $id, 'name' => $id, 'tier' => 1,
            'tax_1_applicable' => true, 'tax_1' => 6, 'tax_2_applicable' => true, 'tax_2' => 10,
        ]);
    }

    /**
     * The menu for tier 1, in ringgit:
     *  - Nasi Lemak 12.50 (15.00 at tier 2), Teh Tarik 4.20, Air Kosong 0.00;
     *  - Kopi 5.00: Size (choose 1) Regular +0 / Large +1.50, and Add-ons (up to 2)
     *    Extra shot +2.00 / Oat milk +1.75 / Syrup +0.50 / Whipped cream +1.00 (off);
     *  - Roti Bakar, priced for tier 2 only.
     *
     * @return array<string, int> item name => id
     */
    private function menu(Business $business): array
    {
        $menu = Menu::query()->forceCreate(['business_id' => $business->id, 'name' => 'Main']);
        MenuTier::query()->forceCreate(['menu_id' => $menu->id, 'tier' => 1]);
        $category = MenuCategory::query()->forceCreate(['menu_id' => $menu->id, 'name' => 'Rice']);

        $items = [];
        foreach (['Nasi Lemak' => [1 => 12.5, 2 => 15], 'Teh Tarik' => [1 => 4.2], 'Air Kosong' => [1 => 0], 'Kopi' => [1 => 5], 'Roti Bakar' => [2 => 6]] as $name => $prices) {
            $item = MenuItem::query()->forceCreate(['menu_category_id' => $category->id, 'name' => $name]);
            foreach ($prices as $tier => $price) {
                MenuItemTierPrice::query()->forceCreate(['menu_item_id' => $item->id, 'tier' => $tier, 'price' => $price]);
            }
            $items[$name] = $item->id;
        }

        $groups = ['Size' => [1, ['Regular' => 0, 'Large' => 1.5]], 'Add-ons' => [2, ['Extra shot' => 2, 'Oat milk' => 1.75, 'Syrup' => 0.5, 'Whipped cream' => 1]]];
        $order = 0;
        foreach ($groups as $name => [$max, $options]) {
            $group = ModifierGroup::query()->forceCreate(['menu_item_id' => $items['Kopi'], 'name' => $name, 'max_select' => $max, 'sort_order' => $order++]);
            foreach (array_keys($options) as $i => $option) {
                Modifier::query()->forceCreate([
                    'modifier_group_id' => $group->id, 'name' => $option, 'price' => $options[$option], 'sort_order' => $i,
                    'status' => $option !== 'Whipped cream',
                ]);
            }
        }

        return $items;
    }
}
