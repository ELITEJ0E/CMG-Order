<?php

namespace App\Services\Menu;

use App\Data\Menu\MenuEngineeringData;
use App\Data\Menu\MenuEngineeringItemData;
use App\Data\Menu\MenuEngineeringPlacementData;
use App\Data\Menu\MenuEngineeringThresholdData;
use App\Data\Menu\MenuLedgerRowData;
use App\Data\Menu\MenuQuadrant;

/**
 * Menu Engineering (Kasavana and Smith; hi-fi v0.1 `margin`): each item sold
 * is popular when its share of units reaches 70% of an equal share (with 40
 * items, 1.75%), and profitable when its gross profit per unit reaches the
 * set's average (gross profit over units). Stars are both, Plowhorses only
 * popular, Puzzles only profitable, Dogs neither.
 *
 * Every item is placed twice: against the whole menu, and against its own
 * category, so the page can narrow to a category without a request.
 */
final class MenuEngineering
{
    /** Popular from this fraction of an equal share of units. */
    public const POPULAR_AT = 0.7;

    /**
     * @param  list<MenuLedgerRowData>  $ledgerItems  MenuLedger::items()
     */
    public static function of(array $ledgerItems): MenuEngineeringData
    {
        $items = array_values(array_filter($ledgerItems, fn (MenuLedgerRowData $item) => $item->units > 0));

        if ($items === []) {
            return new MenuEngineeringData(items: [], menu: null, categories: []);
        }

        $menu = self::threshold($items);
        $byCategory = [];

        foreach ($items as $item) {
            $byCategory[(string) $item->category][] = $item;
        }

        $categories = array_map(self::threshold(...), $byCategory);
        $menuUnits = array_sum(array_map(fn (MenuLedgerRowData $item) => $item->units, $items));
        $categoryUnits = array_map(fn (array $group) => array_sum(array_map(fn (MenuLedgerRowData $item) => $item->units, $group)), $byCategory);

        $rows = array_map(function (MenuLedgerRowData $item) use ($menu, $categories, $menuUnits, $categoryUnits) {
            $category = (string) $item->category;

            return new MenuEngineeringItemData(
                key: $item->key,
                name: $item->name,
                category: $category,
                subcategory: (string) $item->subcategory,
                units: $item->units,
                grossProfit: $item->grossProfit,
                profitPerUnit: $item->grossProfit / $item->units,
                grossProfitChangePct: $item->grossProfitChangePct,
                menu: self::place($item, $menuUnits, $menu),
                inCategory: self::place($item, $categoryUnits[$category], $categories[$category]),
            );
        }, $items);

        usort($rows, fn (MenuEngineeringItemData $a, MenuEngineeringItemData $b) => [$b->grossProfit, $a->name] <=> [$a->grossProfit, $b->name]);

        return new MenuEngineeringData(items: $rows, menu: $menu, categories: $categories);
    }

    /**
     * Each item's group against the whole menu, by item key: the badge on All
     * Items, the catalogue's item tables and Item Details (hi-fi v1.2). An item
     * with no units in the period has no group.
     *
     * @param  list<MenuLedgerRowData>  $ledgerItems  MenuLedger::items()
     * @return array<string, MenuQuadrant>
     */
    public static function groupsOf(array $ledgerItems): array
    {
        $groups = [];

        foreach (self::of($ledgerItems)->items as $item) {
            $groups[$item->key] = $item->menu->quadrant;
        }

        return $groups;
    }

    /**
     * @param  non-empty-list<MenuLedgerRowData>  $items  each with units
     */
    private static function threshold(array $items): MenuEngineeringThresholdData
    {
        $count = count($items);
        $units = array_sum(array_map(fn (MenuLedgerRowData $item) => $item->units, $items));

        return new MenuEngineeringThresholdData(
            itemCount: $count,
            unitSharePct: self::POPULAR_AT * 100 / $count,
            profitPerUnit: array_sum(array_map(fn (MenuLedgerRowData $item) => $item->grossProfit, $items)) / $units,
        );
    }

    private static function place(MenuLedgerRowData $item, int $units, MenuEngineeringThresholdData $threshold): MenuEngineeringPlacementData
    {
        $share = $item->units / $units * 100;

        return new MenuEngineeringPlacementData(
            unitSharePct: $share,
            quadrant: MenuQuadrant::of(
                popular: $share >= $threshold->unitSharePct,
                profitable: $item->grossProfit / $item->units >= $threshold->profitPerUnit,
            ),
        );
    }
}
