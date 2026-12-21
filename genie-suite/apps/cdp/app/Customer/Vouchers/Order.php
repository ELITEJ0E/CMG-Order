<?php

namespace App\Customer\Vouchers;

/**
 * What the app's backend says of the order a Voucher is for. What it leaves out is not checked: the Wallet can be
 * listed before the order has an outlet, a type, an amount or its lines, and a line-level Voucher's checks wait for
 * lines with their quantities and unit prices.
 */
final readonly class Order
{
    /**
     * @param  int|null  $amountDue  in sen: for a discount, the bill before tax and before this Voucher's discount;
     *                               for a cash voucher, what is left to pay after tax and the other payments (ADR-041)
     * @param  list<OrderLine>|null  $lines  the bill's lines, for a discount on menu items or a line-level Voucher
     * @param  int|null  $promotionDiscount  in sen, what POS promotions took off the bill
     */
    public function __construct(
        public ?string $outletId = null,
        public ?OrderType $orderType = null,
        public ?int $amountDue = null,
        public ?array $lines = null,
        public ?int $promotionDiscount = null,
    ) {}

    /**
     * The same order with the other discounts held on it taken off, for a discount stacked on them (HITL 31): off its
     * amount due, and off each line what they took from it (`$byLine`, line ID ⇒ sen), so together they never take
     * more off the bill, or off a line, than it is worth (B1).
     *
     * @param  array<array-key, int>  $byLine
     */
    public function less(int $discounts, array $byLine = []): self
    {
        if (($discounts === 0 || $this->amountDue === null) && ($byLine === [] || $this->lines === null)) {
            return $this;
        }

        return new self(
            $this->outletId,
            $this->orderType,
            $this->amountDue === null ? null : max(0, $this->amountDue - $discounts),
            $this->lines === null ? null : array_map(fn (OrderLine $line): OrderLine => $line->less($byLine[$line->lineId] ?? 0), $this->lines),
            $this->promotionDiscount,
        );
    }

    /**
     * The same order without the units the earlier uses of a line-level Voucher on it took (V14), for its next use:
     * each line's units less those taken, and its net less what they were worth, so the next use takes the next whole
     * set at what those units are worth. Its amount due is the caller's: `less` takes the earlier uses' discounts off.
     *
     * @param  array<array-key, array{units: int, worth: int}>  $taken  line ID ⇒ the units taken, and their worth in sen
     */
    public function taking(array $taken): self
    {
        if ($taken === [] || $this->lines === null) {
            return $this;
        }

        return new self(
            $this->outletId,
            $this->orderType,
            $this->amountDue,
            array_map(fn (OrderLine $line): OrderLine => $line->taking($taken[$line->lineId]['units'] ?? 0, $taken[$line->lineId]['worth'] ?? 0), $this->lines),
            $this->promotionDiscount,
        );
    }

    /**
     * In sen, the net of the lines for the menu items, or null when the lines are not given.
     *
     * @param  list<string>  $itemIds
     */
    public function netOf(array $itemIds): ?int
    {
        if ($this->lines === null) {
            return null;
        }

        return array_sum(array_map(fn (OrderLine $line): int => in_array($line->itemId, $itemIds, true) ? $line->net : 0, $this->lines));
    }

    /**
     * Whether the lines are given, each with its quantity and unit price: a line-level Voucher is worked out on them.
     */
    public function hasQuantities(): bool
    {
        return $this->lines !== null && array_all($this->lines, fn (OrderLine $line): bool => $line->hasQuantity());
    }
}
