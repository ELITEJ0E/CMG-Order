<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Domain\RuleViolation;

final class InvalidRate extends RuleViolation
{
    public static function outOfRange(int $basisPoints): self
    {
        return new self("A rate is 0 to 10000 basis points (0 to 100 %), got {$basisPoints}.");
    }

    public function errorCode(): string
    {
        return 'invalid_rate';
    }
}
