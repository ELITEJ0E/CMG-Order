<?php

namespace App\Customer\Vouchers;

/**
 * One line of the order the app's backend describes: one menu item, some units of it.
 */
final readonly class OrderLine
{
    /**
     * @param  string  $lineId  the app's key for the line, unique on the order: the CDP's answer per line names it
     * @param  int  $net  in sen, what the line costs now: after POS promotions, and after the stacked discounts held on
     *                    the order (Order::less)
     * @param  int|null  $qty  the units on the line, 1 or more; a line-level Voucher needs it. 0 once the earlier uses of
     *                         the Voucher on the order took them all (taking)
     * @param  int|null  $unitPrice  in sen, one unit's price before promotions; a line-level Voucher needs it
     */
    public function __construct(
        public string $lineId,
        public string $itemId,
        public int $net,
        public ?int $qty = null,
        public ?int $unitPrice = null,
    ) {}

    /**
     * Whether its quantity and unit price are given: its quantity may be 0 once a Voucher's earlier uses took them all.
     */
    public function hasQuantity(): bool
    {
        return $this->qty !== null && $this->qty >= 0 && $this->unitPrice !== null;
    }

    /**
     * In sen, what one of its units is worth now: its unit price, or its share of the line's net when promotions or
     * stacked discounts took some of the line (never more than the net, so the line's units together never are). 0 for a
     * line without a quantity, or with no unit left.
     */
    public function unitValue(): int
    {
        return $this->hasQuantity() && $this->qty > 0 ? max(0, min((int) $this->unitPrice, intdiv($this->net, $this->qty))) : 0;
    }

    /**
     * The same line with `$off` sen less of its net, never below 0.
     */
    public function less(int $off): self
    {
        return $off === 0 ? $this : new self($this->lineId, $this->itemId, max(0, $this->net - $off), $this->qty, $this->unitPrice);
    }

    /**
     * The same line without the units the earlier uses of a line-level Voucher took from it, and what they were worth
     * (V14): never below 0 units or 0 sen.
     */
    public function taking(int $units, int $worth): self
    {
        if ($units === 0 && $worth === 0) {
            return $this;
        }

        return new self($this->lineId, $this->itemId, max(0, $this->net - $worth), $this->qty === null ? null : max(0, $this->qty - $units), $this->unitPrice);
    }
}
