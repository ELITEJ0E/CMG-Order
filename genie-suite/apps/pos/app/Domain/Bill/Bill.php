<?php

declare(strict_types=1);

namespace App\Domain\Bill;

use App\Domain\Money\CashRounding;
use App\Domain\Money\Money;
use App\Domain\Money\RoundedCash;

/**
 * An order's bill, in ADR-041's order: gross, less discounts, gives net; the service charge on the net it applies
 * to; tax on the net it applies to plus the service charge; the total. `gross`, `discount` (the CDP's
 * `promotion_discount`), `serviceCharge`, `tax` and `total` are the figures `OrderCompleted` carries; what was
 * collected is the total, or `cash()` when paid in cash.
 */
final readonly class Bill
{
    /**
     * @param  list<BillLine>  $lines  the charged lines, in the order's order (voided lines are not on the bill)
     * @param  list<AppliedDiscount>  $discounts  in the order they were given
     */
    public function __construct(
        public array $lines,
        public array $discounts,
        public Money $gross,
        public Money $discount,
        public Money $net,
        public Money $serviceCharge,
        public Money $tax,
        public Money $total,
    ) {}

    /** The total rounded to 5 sen, and the rounding line: only for a bill paid wholly in cash. */
    public function cash(): RoundedCash
    {
        return CashRounding::toFiveSen($this->total);
    }

    public function line(string $lineId): ?BillLine
    {
        foreach ($this->lines as $line) {
            if ($line->lineId === $lineId) {
                return $line;
            }
        }

        return null;
    }
}
