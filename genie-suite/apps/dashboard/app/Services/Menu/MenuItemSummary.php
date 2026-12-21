<?php

namespace App\Services\Menu;

use App\Data\Menu\ItemMixData;
use App\Data\Menu\MenuItemData;
use App\Data\Menu\MenuQuadrant;
use App\Data\Menu\UnitEconomicsData;
use App\Services\Dashboard\DashboardFilters;

/**
 * A menu item's core content (hi-fi v0.1, Item Details): the item, its four
 * figures, what one unit earns, its net sales by outlet, region, order type,
 * channel and daypart (the channels are its Profile's Sold At), and its Menu
 * Engineering group against the whole menu (null when it sold nothing in the
 * period). Item Details and the item slide-in both read it, so the two agree.
 */
final class MenuItemSummary
{
    public function __construct(
        private readonly MenuItemQuery $menuItemQuery,
        private readonly MenuKpis $menuKpis,
        private readonly MenuItemMix $menuItemMix,
        private readonly MenuLedgerQuery $menuLedgerQuery,
    ) {}

    /**
     * @return array{item: MenuItemData, metrics: array<string, mixed>, unitEconomics: UnitEconomicsData, mix: ItemMixData, group: MenuQuadrant|null}|null
     */
    public function for(DashboardFilters $filters, string $code): ?array
    {
        $item = $this->menuItemQuery->find($filters, $code);

        if ($item === null) {
            return null;
        }

        return [
            'item' => $item,
            'metrics' => $this->menuKpis->forItem($filters, $code),
            'unitEconomics' => $this->menuItemQuery->unitEconomics($filters, $code),
            'mix' => $this->menuItemMix->for($filters, $code),
            'group' => MenuEngineering::groupsOf($this->menuLedgerQuery->for($filters)->items())[$code] ?? null,
        ];
    }
}
