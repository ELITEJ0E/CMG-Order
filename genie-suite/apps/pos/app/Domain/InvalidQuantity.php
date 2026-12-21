<?php

declare(strict_types=1);

namespace App\Domain;

final class InvalidQuantity extends RuleViolation
{
    public static function notPositive(string $what, int $quantity): self
    {
        return new self("{$what} is at least 1, got {$quantity}.");
    }

    public function errorCode(): string
    {
        return 'invalid_quantity';
    }
}
