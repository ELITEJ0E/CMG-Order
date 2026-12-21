<?php

namespace App\Catalog;

use App\Domain\Menu\ModifierGroup;
use App\Domain\Menu\ModifierSelection;
use App\Domain\Menu\ModifierViolationCode;
use App\Domain\Menu\SelectedOption;

/**
 * The options an item's popup opens with for one of its groups: each one of the group's active options, a quantity
 * above 1 only on one that takes quantities, and no more in all than the group's max. They may be fewer than its
 * min: the cashier then picks the rest. Checked with B2's ModifierSelection, so the catalogue and the order rules agree.
 */
final class DefaultOptions
{
    /**
     * What is wrong with `$defaults` for `$group`; empty when they are fine.
     *
     * @param  list<array{option_id: string, quantity?: int}>  $defaults
     * @param  array<string, string>  $labels  how to name each option ID in a message (its code), by ID
     * @return list<string>
     */
    public static function problems(ModifierGroup $group, array $defaults, array $labels = []): array
    {
        $selection = new ModifierSelection(array_map(
            fn (array $default): SelectedOption => new SelectedOption($group->id, $default['option_id'], $default['quantity'] ?? 1),
            $defaults,
        ));
        $problems = [];

        foreach ($selection->validate([$group]) as $violation) {
            $option = $labels[$violation->optionId ?? ''] ?? $violation->optionId;
            $problem = match ($violation->code) {
                ModifierViolationCode::UnknownOption => "The default option {$option} is not one of the group's active options.",
                ModifierViolationCode::QuantityNotAllowed => "The default option {$option} does not take a quantity above 1.",
                ModifierViolationCode::OverMax => "The default options are more than the group's max of {$group->max}.",
                default => null,
            };

            if ($problem !== null) {
                $problems[] = $problem;
            }
        }

        return $problems;
    }
}
