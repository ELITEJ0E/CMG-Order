<?php

declare(strict_types=1);

namespace App\Cdp;

/**
 * Where points the CDP holds on an order stand (`points_holds.status`):
 *
 *   held       held for the order, which is not paid yet
 *   spent      listed on the order's OrderCompleted (final); the CDP confirms them
 *              when it takes the event, late if it had freed them
 *   releasing  to be given back (DELETE), tried until the CDP answers
 *   released   the CDP gave them back (or had already, or has no such hold)
 *   expired    the CDP freed them at `held_until`, with no call from here
 */
enum PointsHoldStatus: string
{
    case Held = 'held';

    case Spent = 'spent';

    case Releasing = 'releasing';

    case Released = 'released';

    case Expired = 'expired';
}
