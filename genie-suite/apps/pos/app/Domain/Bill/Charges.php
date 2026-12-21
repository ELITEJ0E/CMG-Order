<?php

declare(strict_types=1);

namespace App\Domain\Bill;

use App\Domain\Money\Rate;

/**
 * An outlet's charges, from its settings: never constants in the rules. The service charge is for table service
 * (dine-in at a table); the tax is SST, charged on the lines it applies to plus the service charge. The prototype
 * charges 10 % service on dine-in lines only and 6 % SST on takeaway lines too (plan C4).
 */
final readonly class Charges
{
    public function __construct(
        public Rate $serviceChargeRate,
        public bool $serviceChargeOnTakeaway,
        public Rate $taxRate,
        public bool $taxOnTakeaway,
    ) {}
}
