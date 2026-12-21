<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\State\Transitions;

/**
 * An order's life. Open orders are being taken (or eaten, at a table); a walk-in order can be held and resumed.
 * Cancelled is an open order dropped at the counter (cancel reasons, no PIN); voided is an unpaid order written off
 * after it reached the kitchen (manager approval). A completed order is paid; refunds move it on, a partial refund
 * any number of times. Merged is a table's order whose lines went to another table's order (B9's `OrdersMerged`): no
 * sale of its own.
 */
enum OrderStatus: string
{
    use Transitions;

    case Open = 'open';
    case Held = 'held';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Voided = 'voided';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
    case Merged = 'merged';

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Open => in_array($to, [self::Held, self::Completed, self::Cancelled, self::Voided, self::Merged], true),
            // A held order is resumed before it is paid; one never resumed can still be cancelled.
            self::Held => in_array($to, [self::Open, self::Cancelled], true),
            self::Completed => in_array($to, [self::PartiallyRefunded, self::Refunded], true),
            self::PartiallyRefunded => in_array($to, [self::PartiallyRefunded, self::Refunded], true),
            self::Cancelled, self::Voided, self::Refunded, self::Merged => false,
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Cancelled, self::Voided, self::Refunded, self::Merged], true);
    }

    /** Paid and completed, refunded since or not: a sale the CDP hears of (B11). */
    public function isSold(): bool
    {
        return in_array($this, [self::Completed, self::PartiallyRefunded, self::Refunded], true);
    }
}
