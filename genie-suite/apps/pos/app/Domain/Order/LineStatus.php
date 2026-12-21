<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\State\Transitions;

/**
 * A line's life. An unsent line is deleted, not voided: it never reached the kitchen. Send moves it to sent (the
 * kitchen's Preparing); a sent or served line is voided with a reason and a manager's approval.
 */
enum LineStatus: string
{
    use Transitions;

    case Unsent = 'unsent';
    case Sent = 'sent';
    case Served = 'served';
    case Voided = 'voided';

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Unsent => $to === self::Sent,
            self::Sent => in_array($to, [self::Served, self::Voided], true),
            self::Served => $to === self::Voided,
            self::Voided => false,
        };
    }

    /** Whether the line is on the bill: a voided line charges nothing. */
    public function isCharged(): bool
    {
        return $this !== self::Voided;
    }
}
