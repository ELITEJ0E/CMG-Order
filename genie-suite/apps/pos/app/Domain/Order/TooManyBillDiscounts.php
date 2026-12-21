<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\RuleViolation;

final class TooManyBillDiscounts extends RuleViolation
{
    /** @param  list<string>  $discountIds */
    public static function of(array $discountIds): self
    {
        return new self('An order takes one bill discount, got '.implode(', ', $discountIds).'.');
    }

    public function errorCode(): string
    {
        return 'one_bill_discount_per_order';
    }
}
