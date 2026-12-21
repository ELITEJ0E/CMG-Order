<?php

declare(strict_types=1);

namespace App\Domain\BusinessDay;

use App\Domain\State\Transitions;

/**
 * An outlet's business day. Closing is the end of day under way with its pre-close checks passed; it goes back to
 * open if something reopens (an order, a table). Closed is final: the next day is a new business day.
 */
enum BusinessDayStatus: string
{
    use Transitions;

    case NotOpened = 'not_opened';
    case Open = 'open';
    case Closing = 'closing';
    case Closed = 'closed';

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::NotOpened => $to === self::Open,
            self::Open => $to === self::Closing,
            self::Closing => in_array($to, [self::Open, self::Closed], true),
            self::Closed => false,
        };
    }
}
