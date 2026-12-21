<?php

declare(strict_types=1);

namespace App\Domain\Money;

/** A cash amount after 5-sen rounding: what the customer pays, and the rounding line (`amount` less the exact total). */
final readonly class RoundedCash
{
    public function __construct(
        public Money $amount,
        public Money $adjustment,
    ) {}
}
