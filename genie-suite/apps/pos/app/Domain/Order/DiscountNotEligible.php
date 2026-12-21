<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\RuleViolation;

final class DiscountNotEligible extends RuleViolation
{
    public static function forLine(Discount $discount, Line $line): self
    {
        return new self("Discount {$discount->id} is for category {$discount->categoryId}; line {$line->id} is {$line->categoryId}.");
    }

    public function errorCode(): string
    {
        return 'discount_not_eligible';
    }
}
