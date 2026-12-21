<?php

declare(strict_types=1);

namespace App\Domain\Menu;

use App\Domain\InvalidQuantity;

/** An option the cashier chose for a line, by its group and id, and how many of it. */
final readonly class SelectedOption
{
    public function __construct(
        public string $groupId,
        public string $optionId,
        public int $quantity = 1,
    ) {
        if ($quantity < 1) {
            throw InvalidQuantity::notPositive('An option quantity', $quantity);
        }
    }
}
