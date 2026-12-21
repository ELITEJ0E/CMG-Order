<?php

declare(strict_types=1);

namespace App\Domain\Menu;

use App\Domain\RuleViolation;

/** A modifier group whose own limits cannot be met (catalogue data, not a cashier's choice). */
final class InvalidModifierGroup extends RuleViolation
{
    public static function limits(string $groupId, int $min, int $max): self
    {
        return new self("Modifier group {$groupId} needs 0 <= min <= max and max >= 1, got min {$min}, max {$max}.");
    }

    public function errorCode(): string
    {
        return 'invalid_modifier_group';
    }
}
