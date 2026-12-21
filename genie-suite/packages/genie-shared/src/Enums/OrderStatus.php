<?php

declare(strict_types=1);

namespace Genie\Shared\Enums;

/**
 * Where a mini program order is (`orders.status`). Placed, then paid once its
 * payment is taken. A placed order the customer never paid is cancelled; a paid
 * order that shouldn't count is voided; a paid order staff have refunded in full
 * is refunded (all by staff in the portal, and final). A paid order refunded in
 * part stays paid (`orders.refunded` > 0). Shared so the API and the portal agree
 * on them.
 */
enum OrderStatus: string
{
    case Placed = 'placed';
    case Paid = 'paid';
    case Refunded = 'refunded';
    case Voided = 'voided';
    case Cancelled = 'cancelled';

    /** What the portal calls it. A paid order with refunds shows as "Part refunded" (the portal decides). */
    public function label(): string
    {
        return match ($this) {
            self::Placed => 'Placed',
            self::Paid => 'Paid',
            self::Refunded => 'Refunded',
            self::Voided => 'Voided',
            self::Cancelled => 'Cancelled',
        };
    }
}
