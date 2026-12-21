<?php

declare(strict_types=1);

namespace App\Domain\Menu;

use App\Domain\RuleViolation;

/** A selection priced before it was valid. The violations say what is wrong, for the API to answer field by field. */
final class InvalidModifierSelection extends RuleViolation
{
    /** @param  list<ModifierViolation>  $violations */
    public function __construct(public readonly array $violations)
    {
        $codes = implode(', ', array_map(fn (ModifierViolation $v) => "{$v->code->value} ({$v->groupId})", $violations));

        parent::__construct("The options chosen are not valid: {$codes}.");
    }

    public function errorCode(): string
    {
        return 'invalid_modifier_selection';
    }
}
