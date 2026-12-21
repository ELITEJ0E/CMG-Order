<?php

namespace App\Services\Menu;

use App\Data\Menu\MenuLedgerRowData;
use App\Data\Menu\MenuMoverRowData;
use App\Data\Menu\TopItemRowData;

/**
 * The menu's sales for a period and its comparison, item by item, rolled up to
 * sub-categories, categories and the whole menu on demand. Built by
 * MenuLedgerQuery; holds no query of its own, so a page that shows several
 * levels pays for the mart once.
 *
 * Only items sold in the period get a row. A group's comparison figures
 * include everything it sold then, so a category whose best seller was
 * dropped shows the fall.
 */
final class MenuLedger
{
    /**
     * @param  array<string, array{name: string, category: string, subcategory: string, itemType: ?string, units: int, netSales: float, grossProfit: float}>  $items
     * @param  array<string, array{name: string, category: string, subcategory: string, itemType: ?string, units: int, netSales: float, grossProfit: float}>|null  $previousItems  null when the period has no comparison
     */
    public function __construct(
        private readonly array $items,
        private readonly ?array $previousItems,
    ) {}

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * Items by net sales, largest first.
     *
     * @return list<MenuLedgerRowData>
     */
    public function items(): array
    {
        $totals = $this->totalsOf($this->items);
        $rows = [];

        foreach ($this->items as $code => $item) {
            $previous = $this->previousItems === null ? null : ($this->previousItems[$code] ?? self::nothing());

            $rows[] = $this->row((string) $code, $item['name'], $item['category'], $item['subcategory'], null, $item, $previous, $totals, $item['itemType']);
        }

        return self::byNetSales($rows);
    }

    /**
     * Categories by net sales, largest first. A category's row carries no
     * category or sub-category of its own.
     *
     * @return list<MenuLedgerRowData>
     */
    public function categories(): array
    {
        return $this->groups(
            fn (array $item) => $item['category'],
            fn (array $item) => [$item['category'], null, null],
        );
    }

    /**
     * Every sub-category, each within its category (two categories may share
     * a sub-category's name), by net sales, largest first. Its key is the
     * JSON pair [category, sub-category].
     *
     * @return list<MenuLedgerRowData>
     */
    public function subcategories(): array
    {
        return $this->groups(
            fn (array $item) => json_encode([$item['category'], $item['subcategory']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            fn (array $item) => [$item['subcategory'], $item['category'], $item['subcategory']],
        );
    }

    /**
     * Items gaining or losing share of the menu's units against the comparison
     * period (hi-fi v0.1 Movers): the units' trend of the whole menu is taken
     * out, so an item rises only by outselling the rest. Only items sold in
     * both periods move; a new item has no share before to move from. Rising
     * is the largest gain first, falling the largest loss first. Nothing moves
     * without a comparison.
     *
     * @return array{rising: list<MenuMoverRowData>, falling: list<MenuMoverRowData>}
     */
    public function movers(int $limit): array
    {
        $units = $this->totalsOf($this->items)['units'];
        $previousUnits = $this->previousItems === null ? 0 : $this->totalsOf($this->previousItems)['units'];

        if ($units === 0 || $previousUnits === 0) {
            return ['rising' => [], 'falling' => []];
        }

        $moves = [];

        foreach ($this->items as $code => $item) {
            $before = $this->previousItems[$code]['units'] ?? 0;

            if ($before === 0) {
                continue;
            }

            $share = $item['units'] / $units * 100;

            $moves[] = new MenuMoverRowData(
                key: (string) $code,
                name: $item['name'],
                category: $item['category'],
                subcategory: $item['subcategory'],
                units: $item['units'],
                unitSharePct: $share,
                unitShareChangePts: $share - $before / $previousUnits * 100,
                unitsChangePct: ($item['units'] - $before) / $before * 100,
            );
        }

        $byMove = fn (int $way) => function (MenuMoverRowData $a, MenuMoverRowData $b) use ($way): int {
            return [$way * $b->unitShareChangePts, $a->name] <=> [$way * $a->unitShareChangePts, $b->name];
        };

        $rising = array_values(array_filter($moves, fn (MenuMoverRowData $row) => $row->unitShareChangePts > 0));
        $falling = array_values(array_filter($moves, fn (MenuMoverRowData $row) => $row->unitShareChangePts < 0));
        usort($rising, $byMove(1));
        usort($falling, $byMove(-1));

        return [
            'rising' => array_slice($rising, 0, $limit),
            'falling' => array_slice($falling, 0, $limit),
        ];
    }

    /**
     * The period's items with the most units, most first (ties by name), each
     * with its share of the menu's units and its rank by units in the
     * comparison period: null when it did not sell then, or with no
     * comparison.
     *
     * @return list<TopItemRowData>
     */
    public function topByUnits(int $count): array
    {
        $units = $this->totalsOf($this->items)['units'];
        $previousRanks = $this->previousItems === null ? [] : array_flip(self::codesByUnits($this->previousItems));
        $rows = [];

        foreach (array_slice(self::codesByUnits($this->items), 0, $count) as $index => $code) {
            $item = $this->items[$code];

            $rows[] = new TopItemRowData(
                key: $code,
                name: $item['name'],
                category: $item['category'],
                subcategory: $item['subcategory'],
                rank: $index + 1,
                units: $item['units'],
                sharePct: $units > 0 ? $item['units'] / $units * 100 : 0.0,
                previousRank: isset($previousRanks[$code]) ? $previousRanks[$code] + 1 : null,
            );
        }

        return $rows;
    }

    /**
     * The codes of the period's items with the most units, as topByUnits()
     * ranks them.
     *
     * @return list<string>
     */
    public function topCodes(int $count): array
    {
        return array_slice(self::codesByUnits($this->items), 0, $count);
    }

    public function total(): MenuLedgerRowData
    {
        $current = $this->totalsOf($this->items);
        $previous = $this->previousItems === null ? null : $this->totalsOf($this->previousItems);

        return $this->row('menu', 'Menu', null, null, count($this->items), $current, $previous, $current);
    }

    /**
     * @param  callable(array{category: string, subcategory: string}): string  $keyOf
     * @param  callable(array{category: string, subcategory: string}): array{string, ?string, ?string}  $describe  a group's name, category and sub-category, from any of its items
     * @return list<MenuLedgerRowData>
     */
    private function groups(callable $keyOf, callable $describe): array
    {
        $current = self::rollUp($this->items, $keyOf);
        $previous = $this->previousItems === null ? null : self::rollUp($this->previousItems, $keyOf);
        $totals = $this->totalsOf($this->items);
        $rows = [];

        foreach ($current as $key => $group) {
            [$name, $category, $subcategory] = $describe($group['first']);

            $rows[] = $this->row(
                (string) $key,
                $name,
                $category,
                $subcategory,
                $group['itemCount'],
                $group,
                $previous === null ? null : ($previous[$key] ?? self::nothing()),
                $totals,
            );
        }

        return self::byNetSales($rows);
    }

    /**
     * @param  array{units: int, netSales: float, grossProfit: float}  $current
     * @param  array{netSales: float, grossProfit: float}|null  $previous
     * @param  array{units: int, netSales: float, grossProfit: float}  $totals
     */
    private function row(
        string $key,
        string $name,
        ?string $category,
        ?string $subcategory,
        ?int $itemCount,
        array $current,
        ?array $previous,
        array $totals,
        ?string $itemType = null,
    ): MenuLedgerRowData {
        return new MenuLedgerRowData(
            key: $key,
            name: $name,
            category: $category,
            subcategory: $subcategory,
            itemType: $itemType,
            itemCount: $itemCount,
            units: $current['units'],
            netSales: $current['netSales'],
            grossProfit: $current['grossProfit'],
            grossMarginPct: MenuMarginHelper::marginPct($current['netSales'], $current['grossProfit']),
            unitSharePct: self::share($current['units'], $totals['units']),
            salesSharePct: self::share($current['netSales'], $totals['netSales']),
            profitSharePct: self::share($current['grossProfit'], $totals['grossProfit']),
            previousNetSales: $previous['netSales'] ?? null,
            previousGrossProfit: $previous['grossProfit'] ?? null,
            changePct: self::change($current['netSales'], $previous['netSales'] ?? null),
            grossProfitChangePct: self::change($current['grossProfit'], $previous['grossProfit'] ?? null),
        );
    }

    /**
     * @param  array<string, array{category: string, subcategory: string, units: int, netSales: float, grossProfit: float}>  $items
     * @param  callable(array{category: string, subcategory: string}): string  $keyOf
     * @return array<string, array{first: array{category: string, subcategory: string}, itemCount: int, units: int, netSales: float, grossProfit: float}>
     */
    private static function rollUp(array $items, callable $keyOf): array
    {
        $groups = [];

        foreach ($items as $item) {
            $key = $keyOf($item);
            $groups[$key] ??= ['first' => $item, 'itemCount' => 0, 'units' => 0, 'netSales' => 0.0, 'grossProfit' => 0.0];
            $groups[$key]['itemCount']++;
            $groups[$key]['units'] += $item['units'];
            $groups[$key]['netSales'] += $item['netSales'];
            $groups[$key]['grossProfit'] += $item['grossProfit'];
        }

        return $groups;
    }

    /**
     * @param  array<string, array{units: int, netSales: float, grossProfit: float}>  $items
     * @return array{units: int, netSales: float, grossProfit: float}
     */
    private function totalsOf(array $items): array
    {
        return [
            'units' => array_sum(array_column($items, 'units')),
            'netSales' => (float) array_sum(array_column($items, 'netSales')),
            'grossProfit' => (float) array_sum(array_column($items, 'grossProfit')),
        ];
    }

    /**
     * Item codes by units, most first, ties by name; items with no units left out.
     *
     * @param  array<string, array{name: string, units: int}>  $items
     * @return list<string>
     */
    private static function codesByUnits(array $items): array
    {
        $codes = array_map('strval', array_keys(array_filter($items, fn (array $item) => $item['units'] > 0)));

        usort($codes, fn (string $a, string $b) => [$items[$b]['units'], $items[$a]['name'], $a]
            <=> [$items[$a]['units'], $items[$b]['name'], $b]);

        return $codes;
    }

    /**
     * @return array{units: int, netSales: float, grossProfit: float}
     */
    private static function nothing(): array
    {
        return ['units' => 0, 'netSales' => 0.0, 'grossProfit' => 0.0];
    }

    /**
     * @param  list<MenuLedgerRowData>  $rows
     * @return list<MenuLedgerRowData>
     */
    private static function byNetSales(array $rows): array
    {
        usort($rows, fn (MenuLedgerRowData $a, MenuLedgerRowData $b) => [$b->netSales, $a->name] <=> [$a->netSales, $b->name]);

        return $rows;
    }

    private static function share(float $part, float $whole): float
    {
        return $whole > 0 ? ($part / $whole) * 100 : 0.0;
    }

    private static function change(float $current, ?float $previous): ?float
    {
        if ($previous === null || $previous <= 0) {
            return null;
        }

        return (($current - $previous) / $previous) * 100;
    }
}
