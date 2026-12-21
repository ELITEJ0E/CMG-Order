<?php

namespace App\Customer\Reservations;

enum ReservationStatus: string
{
    /** Held for the order until it is confirmed, released or expires. */
    case Held = 'held';

    /** The completed order used it. Final. */
    case Confirmed = 'confirmed';

    /** Let go: the Member removed it, or spent another amount on the order. */
    case Released = 'released';

    /** Not confirmed in time. */
    case Expired = 'expired';
}
