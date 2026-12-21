<?php

namespace App\Customer\Vouchers;

/**
 * The line-level Vouchers worked out on the order's lines (VoucherKind::takesOffLines; ADR-041 §1 as amended): which
 * units each takes, and what comes off each line, before the cap at the amount due (Terms::off). Pure, as Terms is: the
 * lines must have their quantities and unit prices (Order::hasQuantities).
 *
 * A unit is worth its unit price, or less when promotions or stacked discounts took some of its line already: the
 * line's net shared by its units, rounded down (OrderLine::unitValue), so the units taken off a line are never worth
 * more than it. Each use takes a whole set of units, paid and free, and says which (OffTheOrder::took):
 * - Buy 1 Free 1: at least 2 units of the item; the cheapest is free, and the dearest of the rest is the one bought.
 * - Buy X Get Y: the cheapest `get_qty` units of the item got are taken first, then `buy_qty` more units of the item
 *   bought are needed among the rest, the dearest taken. Each unit got is free, or `get_percent` off its value, rounded
 *   down to the sen.
 * - Free item: the item's cheapest unit is free.
 * - Member price: the item's dearest unit, for the member price.
 * - Bundle: the cheapest unit of each item, for the bundle price; what comes off is spread over those units' lines by
 *   their values, by the largest remainder (OffTheOrder::spread).
 * Units of equal value are taken in the order's line order.
 *
 * A stackable one may be used again on the order (V14): each further use is worked on the order without the units the
 * earlier ones took (Order::taking), so it takes the next whole set, and over several uses the cheapest units are the
 * free ones. Units of the item on the order, but all taken, are NotEnoughItems.
 */
final class LineDeals
{
    /**
     * Why the Voucher does not apply to the order's lines, or null when it does: none of its items on the order
     * (NoEligibleItems), too few units or a Bundle's item missing (NotEnoughItems), or nothing would come off
     * (NothingOff).
     */
    public static function notApplicable(Terms $terms, Order $order): ?NotApplicable
    {
        $worked = self::work($terms, $order);

        return $worked instanceof NotApplicable ? $worked : null;
    }

    /**
     * What comes off each line, before the cap at the amount due; or why it does not apply.
     */
    public static function work(Terms $terms, Order $order): NotApplicable|OffTheOrder
    {
        $items = $terms->dealItemIds ?? [];

        return match ($terms->kind) {
            VoucherKind::BuyOneFreeOne => self::buyOneFreeOne($order, (string) ($items[0] ?? '')),
            VoucherKind::BuyXGetY => self::buyXGetY($order, (string) ($items[0] ?? ''), (int) $terms->buyQty, (string) $terms->getItemId, (int) $terms->getQty, $terms->getPercent),
            VoucherKind::FreeItem => self::freeItem($order, (string) ($items[0] ?? '')),
            VoucherKind::MemberPrice => self::memberPrice($order, (string) ($items[0] ?? ''), (int) $terms->dealPrice),
            VoucherKind::Bundle => self::bundle($order, array_map(strval(...), $items), (int) $terms->dealPrice),
            default => OffTheOrder::nothing(),
        };
    }

    /**
     * In sen, the value of the unit a Free item Voucher makes free: its minimum subtotal leaves it out. 0 for any other
     * kind, and without the lines' quantities.
     */
    public static function freeUnitValue(Terms $terms, Order $order): int
    {
        if ($terms->kind !== VoucherKind::FreeItem || ! $order->hasQuantities()) {
            return 0;
        }

        return self::units($order, (string) ($terms->dealItemIds[0] ?? ''))[0]['value'] ?? 0;
    }

    private static function buyOneFreeOne(Order $order, string $item): NotApplicable|OffTheOrder
    {
        $units = self::units($order, $item);

        if (! self::onOrder($order, $item)) {
            return NotApplicable::NoEligibleItems;
        }

        if (self::count($units) < 2) {
            return NotApplicable::NotEnoughItems;
        }

        [$free, $rest] = self::take($units, 1);
        [$bought] = self::take($rest, 1, dearest: true);

        return self::answer($order, self::worth($free), [$free, $bought]);
    }

    private static function buyXGetY(Order $order, string $buyItem, int $buyQty, string $getItem, int $getQty, ?int $getPercent): NotApplicable|OffTheOrder
    {
        if (! self::onOrder($order, $getItem) && ! self::onOrder($order, $buyItem)) {
            return NotApplicable::NoEligibleItems;
        }

        $got = self::units($order, $getItem);

        if (self::count($got) < $getQty) {
            return NotApplicable::NotEnoughItems;
        }

        // The cheapest units got are taken first; the units bought are needed among the rest, the dearest taken.
        [$taken, $gotLeft] = self::take($got, $getQty);
        $bought = $buyItem === $getItem ? $gotLeft : self::units($order, $buyItem);

        if (self::count($bought) < $buyQty) {
            return NotApplicable::NotEnoughItems;
        }

        [$paid] = self::take($bought, $buyQty, dearest: true);
        $off = [];

        foreach ($taken as $line => ['value' => $value, 'count' => $count]) {
            $off[$line] = $count * ($getPercent === null ? $value : intdiv($value * $getPercent, 100));
        }

        return self::answer($order, $off, [$taken, $paid]);
    }

    private static function freeItem(Order $order, string $item): NotApplicable|OffTheOrder
    {
        $units = self::units($order, $item);

        if (! self::onOrder($order, $item)) {
            return NotApplicable::NoEligibleItems;
        }

        if ($units === []) {
            return NotApplicable::NotEnoughItems;
        }

        [$free] = self::take($units, 1);

        return self::answer($order, self::worth($free), [$free]);
    }

    private static function memberPrice(Order $order, string $item, int $price): NotApplicable|OffTheOrder
    {
        $units = self::units($order, $item);

        if (! self::onOrder($order, $item)) {
            return NotApplicable::NoEligibleItems;
        }

        if ($units === []) {
            return NotApplicable::NotEnoughItems;
        }

        // The dearest unit, the first line of it.
        [$dearest] = self::take($units, 1, dearest: true);

        return self::answer($order, array_map(fn (array $unit): int => max(0, $unit['value'] - $price), $dearest), [$dearest]);
    }

    /**
     * @param  list<string>  $items
     */
    private static function bundle(Order $order, array $items, int $price): NotApplicable|OffTheOrder
    {
        if (! array_any($items, fn (string $item): bool => self::onOrder($order, $item))) {
            return NotApplicable::NoEligibleItems;
        }

        $chosen = [];

        foreach ($items as $item) {
            if (($units = self::units($order, $item)) === []) {
                return NotApplicable::NotEnoughItems;
            }

            $chosen[] = $units[0];
        }

        usort($chosen, fn (array $a, array $b): int => $a['position'] <=> $b['position']);
        $values = array_column($chosen, 'value', 'line');
        $off = array_sum($values) - $price;
        $took = array_map(fn (int $value): array => ['value' => $value, 'count' => 1], $values);

        return $off <= 0 ? NotApplicable::NothingOff : self::answer($order, OffTheOrder::spread($off, $values)->lines ?? [], [$took]);
    }

    /**
     * Whether the item is on the order, with its quantity: its units may all be taken by the Voucher's earlier uses.
     */
    private static function onOrder(Order $order, string $item): bool
    {
        return array_any($order->lines ?? [], fn (OrderLine $line): bool => $line->itemId === $item && $line->hasQuantity());
    }

    /**
     * The item's units left on the order, a row per line, the cheapest first, ties in line order.
     *
     * @return list<array{line: array-key, value: int, qty: int, position: int}>
     */
    private static function units(Order $order, string $item): array
    {
        $units = [];

        foreach ($order->lines ?? [] as $position => $line) {
            if ($line->itemId === $item && $line->hasQuantity() && $line->qty > 0) {
                $units[] = ['line' => $line->lineId, 'value' => $line->unitValue(), 'qty' => (int) $line->qty, 'position' => $position];
            }
        }

        // usort is stable: lines of equal value stay in line order.
        usort($units, fn (array $a, array $b): int => $a['value'] <=> $b['value']);

        return $units;
    }

    /**
     * @param  list<array{line: array-key, value: int, qty: int, position: int}>  $units
     */
    private static function count(array $units): int
    {
        return array_sum(array_column($units, 'qty'));
    }

    /**
     * The cheapest `$wanted` units, or the dearest (ties in line order): how many from each line and what each is
     * worth, and the units left, the cheapest first.
     *
     * @param  list<array{line: array-key, value: int, qty: int, position: int}>  $units
     * @return array{0: array<array-key, array{value: int, count: int}>, 1: list<array{line: array-key, value: int, qty: int, position: int}>}
     */
    private static function take(array $units, int $wanted, bool $dearest = false): array
    {
        $order = $units;

        if ($dearest) {
            usort($order, fn (array $a, array $b): int => [$b['value'], $a['position']] <=> [$a['value'], $b['position']]);
        }

        $taken = [];

        foreach ($order as $unit) {
            if ($wanted <= 0) {
                break;
            }

            $count = min($wanted, $unit['qty']);
            $taken[$unit['line']] = ['value' => $unit['value'], 'count' => $count];
            $wanted -= $count;
        }

        $left = [];

        foreach ($units as $unit) {
            if (($qty = $unit['qty'] - ($taken[$unit['line']]['count'] ?? 0)) > 0) {
                $left[] = [...$unit, 'qty' => $qty];
            }
        }

        return [$taken, $left];
    }

    /**
     * What the units taken are worth, line ID ⇒ sen: what comes off when they are free.
     *
     * @param  array<array-key, array{value: int, count: int}>  $taken
     * @return array<array-key, int>
     */
    private static function worth(array $taken): array
    {
        return array_map(fn (array $unit): int => $unit['value'] * $unit['count'], $taken);
    }

    /**
     * What comes off each line, in the order's line order, only the lines something comes off, and the units the use
     * took of each line, paid and free: nothing off is NothingOff.
     *
     * @param  array<array-key, int>  $off
     * @param  list<array<array-key, array{value: int, count: int}>>  $sets  the units taken, by what they were taken for
     */
    private static function answer(Order $order, array $off, array $sets): NotApplicable|OffTheOrder
    {
        $lines = [];
        $took = [];

        foreach ($order->lines ?? [] as $line) {
            if (($off[$line->lineId] ?? 0) > 0) {
                $lines[$line->lineId] = $off[$line->lineId];
            }

            foreach ($sets as $taken) {
                if (isset($taken[$line->lineId])) {
                    $took[$line->lineId] = [
                        'units' => ($took[$line->lineId]['units'] ?? 0) + $taken[$line->lineId]['count'],
                        'worth' => ($took[$line->lineId]['worth'] ?? 0) + $taken[$line->lineId]['count'] * $taken[$line->lineId]['value'],
                    ];
                }
            }
        }

        return $lines === [] ? NotApplicable::NothingOff : new OffTheOrder(array_sum($lines), $lines, $took);
    }
}
