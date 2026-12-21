<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Prices an order's lines from the menu the store serves (Menu::servedAt), the
 * one the mini program shows, in sen. The browser's prices are not taken.
 *
 *  - A line's unit price is its item's price for the store's tier, plus each
 *    chosen option's price.
 *  - An option is found by its name among the item's options on sale, its
 *    groups and their options in menu order. Each is taken once, and a group
 *    takes no more than its `max_select` (one, in a single-choice group), as
 *    checkout picks them.
 *  - The charges are the store's (Store::charges()), each its rate % of the
 *    subtotal rounded to the sen, as checkout works them out. Points as money
 *    off come off the subtotal before them (bill()).
 *
 * A line is refused (422) when the store does not sell its item now (not on its
 * menu, switched off, deleted, or no price for its tier), or when it names an
 * option the item does not have.
 */
final class OrderPricer
{
    /**
     * @param  list<array{item_id: int|string, qty: int|string, options?: list<string>|null}>  $lines  validated
     * @return array{lines: list<array{menu_item_id: int, title: string, options: list<string>, qty: int, unit_price: int, net: int}>, subtotal: int, service_charge: int, tax: int, total: int}
     *
     * @throws ValidationException
     */
    public function price(Store $store, array $lines): array
    {
        $lines = array_values($lines);
        $items = $this->items($store, array_map(static fn (array $line) => (int) $line['item_id'], $lines));

        $priced = [];
        $errors = [];
        foreach ($lines as $i => $line) {
            $item = $items->get((int) $line['item_id']);
            if ($item === null) {
                $errors["lines.{$i}.item_id"] = 'This item is not on this store\'s menu.';

                continue;
            }
            $options = array_values($line['options'] ?? []);
            $extra = $this->options($item, $options);
            if ($extra === null) {
                $errors["lines.{$i}.options"] = 'This item has no such option.';

                continue;
            }

            $unit = $this->sen($item->tierPrices->firstWhere('tier', $store->tier)->price) + $extra;
            $qty = (int) $line['qty'];
            $priced[] = [
                'menu_item_id' => $item->id,
                'title' => $item->name,
                'options' => $options,
                'qty' => $qty,
                'unit_price' => $unit,
                'net' => $qty * $unit,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $bill = $this->bill($store, array_sum(array_column($priced, 'net')));

        return [
            'lines' => $priced,
            'subtotal' => $bill['subtotal'],
            'service_charge' => $bill['service_charge'],
            'tax' => $bill['tax'],
            'total' => $bill['total'],
        ];
    }

    /**
     * The bill on a subtotal, in sen, with points as money off: the discount comes
     * off the subtotal before tax (the CDP contract, §3.2), and each of the store's
     * charges is its rate % of what is left, rounded to the sen.
     *
     * @return array{subtotal: int, points_discount: int, service_charge: int, tax: int, total: int, charges: list<array{label: string, rate: float, amount: int}>}
     */
    public function bill(Store $store, int $subtotal, int $discount = 0): array
    {
        $discount = max(0, min($discount, $subtotal));
        $due = $subtotal - $discount;
        $serviceCharge = 0;
        $tax = 0;
        $charges = [];
        foreach ($store->charges() as $charge) {
            $amount = (int) round($due * $charge['rate'] / 100);
            if ($charge['service']) {
                $serviceCharge += $amount;
            } else {
                $tax += $amount;
            }
            $charges[] = ['label' => $charge['label'], 'rate' => $charge['rate'], 'amount' => $amount];
        }

        return [
            'subtotal' => $subtotal,
            'points_discount' => $discount,
            'service_charge' => $serviceCharge,
            'tax' => $tax,
            'total' => $due + $serviceCharge + $tax,
            'charges' => $charges,
        ];
    }

    /**
     * Those of the named items the store sells now, by ID.
     *
     * @param  list<int>  $ids
     * @return Collection<int, MenuItem>
     */
    private function items(Store $store, array $ids): Collection
    {
        $menu = Menu::query()->servedAt($store)->first();
        if ($menu === null) {
            return new Collection;
        }

        return MenuItem::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->where('status', true)
            ->whereIn('menu_category_id', MenuCategory::query()->where('menu_id', $menu->id)->where('status', true)->select('id'))
            ->with([
                'tierPrices' => fn ($q) => $q->where('tier', $store->tier),
                'storeOverrides' => fn ($q) => $q->where('store_id', $store->id),
                'modifierGroups.modifiers' => fn ($q) => $q->where('status', true),
            ])
            ->get()
            ->filter(fn (MenuItem $item) => $item->isSoldAt($store))
            ->keyBy('id');
    }

    /**
     * What the chosen options add to the item's price, in sen; null when one is
     * not among the item's options, or its group has no room left for it.
     *
     * @param  list<string>  $names
     */
    private function options(MenuItem $item, array $names): ?int
    {
        $extra = 0;
        $taken = [];   // modifier ID => true
        $counts = [];  // group ID => options taken from it
        foreach ($names as $name) {
            $found = null;
            foreach ($item->modifierGroups as $group) {
                if ($group->max_select !== null && ($counts[$group->id] ?? 0) >= $group->max_select) {
                    continue;
                }
                foreach ($group->modifiers as $modifier) {
                    if ($modifier->name === $name && ! isset($taken[$modifier->id])) {
                        $found = $modifier;
                        $counts[$group->id] = ($counts[$group->id] ?? 0) + 1;

                        break 2;
                    }
                }
            }
            if ($found === null) {
                return null;
            }
            $taken[$found->id] = true;
            $extra += $this->sen($found->price);
        }

        return $extra;
    }

    private function sen(int|float|string $ringgit): int
    {
        return (int) round((float) $ringgit * 100);
    }
}
