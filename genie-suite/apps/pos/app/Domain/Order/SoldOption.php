<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\InvalidQuantity;
use App\Domain\Menu\SelectedOption;
use App\Domain\Money\Money;

/**
 * An option on a line as it was sold: its group and option, the name the ticket showed, its price on top of the
 * item's (as the device charged it, from its catalogue then) and how many.
 */
final readonly class SoldOption
{
    public function __construct(
        public string $groupId,
        public string $optionId,
        public string $name,
        public Money $price,
        public int $quantity = 1,
    ) {
        $price->assertNotNegative('An option price');
        if ($quantity < 1) {
            throw InvalidQuantity::notPositive('An option quantity', $quantity);
        }
    }

    /** What it adds to one unit of its line: its price times its quantity. */
    public function charge(): Money
    {
        return $this->price->multiply($this->quantity);
    }

    public function toSelected(): SelectedOption
    {
        return new SelectedOption($this->groupId, $this->optionId, $this->quantity);
    }
}
