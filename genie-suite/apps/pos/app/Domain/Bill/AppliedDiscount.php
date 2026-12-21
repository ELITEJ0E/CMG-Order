<?php

declare(strict_types=1);

namespace App\Domain\Bill;

use App\Domain\Money\Money;

/**
 * A discount as it came off this bill: its amount (zero when an item discount found no line of its category) and,
 * for an item discount, the line it came off.
 */
final readonly class AppliedDiscount
{
    public function __construct(
        public string $discountId,
        public Money $amount,
        public ?string $lineId = null,
    ) {}
}
