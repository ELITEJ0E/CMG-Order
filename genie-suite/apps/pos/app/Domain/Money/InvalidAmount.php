<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Domain\RuleViolation;

/** An amount that must not be negative (a price, a discount, a cap) was. */
final class InvalidAmount extends RuleViolation
{
    public static function negative(string $what, Money $amount): self
    {
        return new self("{$what} cannot be negative, got {$amount->sen} sen.");
    }

    public function errorCode(): string
    {
        return 'invalid_amount';
    }
}
