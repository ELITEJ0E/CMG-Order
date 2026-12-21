<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Money\Money;

/**
 * A discount on an order, as the device applied it from its catalogue: the catalogue discount's ID, its code and name
 * (what the receipt prints) and its terms then. `taken` is what it takes off the bill as the order stands, and
 * `lineId` the line an item discount comes off (null for a bill discount, or an item discount with no line of its
 * category yet): worked out with B2's BillCalculator each time the bill changes, the same on the device and the server.
 */
final readonly class OrderDiscount
{
    public function __construct(
        public string $discountId,
        public string $code,
        public string $name,
        public DiscountTerms $terms,
        public Money $taken,
        public ?string $lineId,
    ) {}

    public function isBillLevel(): bool
    {
        return $this->terms->level === DiscountLevel::Bill;
    }

    public function toDiscount(): Discount
    {
        return $this->terms->toDiscount($this->discountId);
    }

    public function taking(Money $taken, ?string $lineId): self
    {
        return new self($this->discountId, $this->code, $this->name, $this->terms, $taken, $lineId);
    }
}
