<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\RuleViolation;

final class DiscountAppliedTwice extends RuleViolation
{
    public static function of(string $discountId): self
    {
        return new self("Discount {$discountId} is applied to the order once.");
    }

    public function errorCode(): string
    {
        return 'discount_applied_twice';
    }
}
