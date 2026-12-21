<?php

declare(strict_types=1);

namespace App\Domain\State;

/**
 * For a status enum: `transitionTo()` checks the enum's own `canTransitionTo()`, so each machine states its rules in
 * one match and every machine refuses a move the same way.
 */
trait Transitions
{
    abstract public function canTransitionTo(self $to): bool;

    public function transitionTo(self $to): self
    {
        if (! $this->canTransitionTo($to)) {
            throw IllegalTransition::between($this, $to);
        }

        return $to;
    }
}
