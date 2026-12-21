<?php

declare(strict_types=1);

namespace App\Domain\State;

use App\Domain\RuleViolation;
use BackedEnum;

final class IllegalTransition extends RuleViolation
{
    public static function between(BackedEnum $from, BackedEnum $to): self
    {
        $machine = (new \ReflectionClass($from))->getShortName();

        return new self("{$machine} cannot go from {$from->value} to {$to->value}.");
    }

    public function errorCode(): string
    {
        return 'illegal_transition';
    }
}
