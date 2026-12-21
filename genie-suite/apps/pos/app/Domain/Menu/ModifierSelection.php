<?php

declare(strict_types=1);

namespace App\Domain\Menu;

use App\Domain\Money\Money;

/**
 * The options chosen for one line. An option listed twice counts as its quantities added, as the prototype's stepper
 * stores a quantity as repeats.
 */
final readonly class ModifierSelection
{
    /** @param  list<SelectedOption>  $options */
    public function __construct(public array $options = []) {}

    /**
     * What is wrong with this selection for an item offering `$groups`: first each unknown or over-counted option, in
     * the order chosen, then each group short of its minimum or over its max, in the groups' order. Empty when valid.
     *
     * @param  list<ModifierGroup>  $groups
     * @return list<ModifierViolation>
     */
    public function validate(array $groups): array
    {
        $byId = [];
        foreach ($groups as $group) {
            $byId[$group->id] = $group;
        }

        $violations = [];
        $counted = [];
        foreach ($this->quantities() as $groupId => $options) {
            $group = $byId[$groupId] ?? null;
            foreach ($options as $optionId => $quantity) {
                $optionId = (string) $optionId;
                if ($group === null) {
                    $violations[] = new ModifierViolation(ModifierViolationCode::UnknownGroup, (string) $groupId, $optionId);

                    continue;
                }

                $option = $group->option($optionId);
                if ($option === null) {
                    $violations[] = new ModifierViolation(ModifierViolationCode::UnknownOption, $group->id, $optionId);

                    continue;
                }

                if ($quantity > 1 && ! $option->takesQuantity) {
                    $violations[] = new ModifierViolation(ModifierViolationCode::QuantityNotAllowed, $group->id, $optionId);
                }

                $counted[$group->id] = ($counted[$group->id] ?? 0) + $quantity;
            }
        }

        foreach ($groups as $group) {
            $count = $counted[$group->id] ?? 0;
            if ($count === 0 && $group->minimum() > 0) {
                $violations[] = new ModifierViolation(ModifierViolationCode::RequiredGroupMissing, $group->id);
            } elseif ($count < $group->minimum()) {
                $violations[] = new ModifierViolation(ModifierViolationCode::UnderMin, $group->id);
            }

            if ($count > $group->max) {
                $violations[] = new ModifierViolation(ModifierViolationCode::OverMax, $group->id);
            }
        }

        return $violations;
    }

    /**
     * A line's unit price: the item's price plus each chosen option's price times its quantity.
     *
     * @param  list<ModifierGroup>  $groups
     *
     * @throws InvalidModifierSelection when the selection is not valid for `$groups`
     */
    public function unitPrice(Money $itemPrice, array $groups): Money
    {
        $violations = $this->validate($groups);
        if ($violations !== []) {
            throw new InvalidModifierSelection($violations);
        }

        $itemPrice->assertNotNegative('An item price');

        $byId = [];
        foreach ($groups as $group) {
            $byId[$group->id] = $group;
        }

        $price = $itemPrice;
        foreach ($this->quantities() as $groupId => $options) {
            foreach ($options as $optionId => $quantity) {
                $price = $price->add($byId[$groupId]->option((string) $optionId)->price->multiply($quantity));
            }
        }

        return $price;
    }

    /**
     * Quantities by group and option, repeats added, in the order first chosen.
     *
     * @return array<string, array<string, int>>
     */
    public function quantities(): array
    {
        $quantities = [];
        foreach ($this->options as $option) {
            $quantities[$option->groupId][$option->optionId] = ($quantities[$option->groupId][$option->optionId] ?? 0) + $option->quantity;
        }

        return $quantities;
    }
}
