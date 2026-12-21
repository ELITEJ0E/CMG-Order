<?php

declare(strict_types=1);

namespace App\Domain\Bill;

use App\Domain\Money\Money;

/**
 * A line's figures on the bill: its gross (unit price times quantity), its share of the discounts and what is left
 * (`net`, before service charge and tax), and whether the service charge and the tax apply to it. `discount` and
 * `net` are the CDP's `promotion_discount` and `net` for the line.
 */
final readonly class BillLine
{
    public function __construct(
        public string $lineId,
        public Money $gross,
        public Money $discount,
        public Money $net,
        public bool $serviceCharged,
        public bool $taxed,
    ) {}
}
