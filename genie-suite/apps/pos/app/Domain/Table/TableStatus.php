<?php

declare(strict_types=1);

namespace App\Domain\Table;

use App\Domain\State\Transitions;

/**
 * A table's life on the floor plan. Seated has guests and an open bill; billed is the Bill state (the bill printed).
 * Paying, or moving or merging the table away, frees it. A QR pay-later session is a property of the seated table's
 * session, not a state of its own.
 */
enum TableStatus: string
{
    use Transitions;

    case Free = 'free';
    case Seated = 'seated';
    case Billed = 'billed';

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Free => $to === self::Seated,
            self::Seated => in_array($to, [self::Billed, self::Free], true),
            // More items after the bill was printed seat the table again.
            self::Billed => in_array($to, [self::Seated, self::Free], true),
        };
    }
}
