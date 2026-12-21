<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\RuleViolation;

final class LinesCannotMerge extends RuleViolation
{
    public static function between(Line $into, Line $other): self
    {
        return new self("Line {$other->id} cannot merge into line {$into->id}: only unsent lines that are the same merge.");
    }

    public function errorCode(): string
    {
        return 'lines_cannot_merge';
    }
}
