<?php

declare(strict_types=1);

namespace App\Domain\Refund;

/**
 * What a refund pays back: units of the order's lines and their share of the bill (`OrderRefunded`), or one payment
 * the order did not need, with no lines (`PaymentRefunded`: a late payment, B6).
 */
enum RefundKind: string
{
    case Sale = 'sale';
    case Payment = 'payment';
}
