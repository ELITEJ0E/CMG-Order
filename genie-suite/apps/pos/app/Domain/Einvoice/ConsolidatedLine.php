<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Money\Money;

/**
 * A line of a consolidated e-invoice or consolidated refund note (B14c): one counter's receipts of one day, as runs of
 * numbers, and the sums of their figures to the sen. `taxable` is the net and service charge of the receipts that bear
 * tax; `untaxed` that of those that bear none (an outlet charging no SST, a takeaway untaxed): together `net` plus
 * `serviceCharge`.
 */
final readonly class ConsolidatedLine
{
    public function __construct(
        public string $businessDate,
        public string $description,
        public Money $gross,
        public Money $discount,
        public Money $net,
        public Money $serviceCharge,
        public Money $tax,
        public Money $taxable,
        public Money $untaxed,
    ) {}
}
