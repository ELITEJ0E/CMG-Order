<?php

declare(strict_types=1);

namespace App\Domain\Menu;

use App\Domain\Money\Money;

/**
 * One choice in a modifier group, at its price on top of the item's. One that takes a quantity can be chosen more
 * than once (2× Truffle Mayo); the group's min and max count the quantities.
 */
final readonly class ModifierOption
{
    public function __construct(
        public string $id,
        public Money $price,
        public bool $takesQuantity = false,
    ) {
        $price->assertNotNegative('An option price');
    }
}
