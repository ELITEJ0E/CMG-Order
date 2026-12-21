<?php

declare(strict_types=1);

namespace App\Domain\Refund;

use App\Domain\Money\Money;
use App\Domain\Payment\Tender;

/**
 * A refund's part paid back against one of the order's payments: by its tender, or in cash for any tender (cash for a
 * card sale, with a manager's approval: plan C5). `amount` is the sen of the refund it settles; `rounding` is cash's
 * 5-sen rounding of that amount (0 for other tenders), so `paidBack()` is what changed hands.
 */
final readonly class RefundPart
{
    public function __construct(
        public string $paymentId,
        public Tender $tender,
        public Money $amount,
        public Money $rounding,
    ) {}

    public function paidBack(): Money
    {
        return $this->amount->add($this->rounding);
    }

    /**
     * What the parts paid back: their amounts and rounding.
     *
     * @param  iterable<self>  $parts
     */
    public static function paidBackBy(iterable $parts): Money
    {
        $paidBack = [];
        foreach ($parts as $part) {
            $paidBack[] = $part->paidBack();
        }

        return Money::sum($paidBack);
    }

    /**
     * The cash paid back by the parts: the cash parts' amounts and rounding, out of a drawer.
     *
     * @param  list<self>  $parts
     */
    public static function cash(array $parts): Money
    {
        return self::paidBackBy(array_filter($parts, fn (self $part) => $part->tender->isCash()));
    }
}
