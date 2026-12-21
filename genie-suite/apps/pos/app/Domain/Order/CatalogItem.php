<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Menu\ModifierGroup;
use App\Domain\Money\Money;

/**
 * An item as the server's catalogue has it now, to check a line sold from a device's copy: its price, whether it is
 * still on the menu and available on the POS at the outlet, and the modifier groups it offers now, each with its
 * active options and whether the item requires it.
 */
final readonly class CatalogItem
{
    /** @param  list<ModifierGroup>  $modifierGroups */
    public function __construct(
        public string $id,
        public Money $price,
        public array $modifierGroups,
        public bool $active = true,
        public bool $availableAtPos = true,
    ) {}

    /** The option's price now, or null when the item offers no such option. */
    public function optionPrice(string $groupId, string $optionId): ?Money
    {
        foreach ($this->modifierGroups as $group) {
            if ($group->id === $groupId) {
                return $group->option($optionId)?->price;
            }
        }

        return null;
    }
}
