<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Domain\RuleViolation;

final class InvalidAllocation extends RuleViolation
{
    public static function noWeights(): self
    {
        return new self('An amount is allocated over at least one weight.');
    }

    public static function negativeWeight(int $weight): self
    {
        return new self("Allocation weights cannot be negative, got {$weight}.");
    }

    public static function allWeightsZero(Money $amount): self
    {
        return new self("{$amount->sen} sen cannot be allocated when every weight is zero.");
    }

    public function errorCode(): string
    {
        return 'invalid_allocation';
    }
}
