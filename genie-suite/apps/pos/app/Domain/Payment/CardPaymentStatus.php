<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\State\Transitions;

/** A card payment on the terminal: waiting for the card, then approved, or declined and retried (or another tender). */
enum CardPaymentStatus: string
{
    use Transitions;

    case Waiting = 'waiting';
    case Approved = 'approved';
    case Declined = 'declined';

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Waiting => in_array($to, [self::Approved, self::Declined], true),
            self::Declined => $to === self::Waiting,
            self::Approved => false,
        };
    }
}
