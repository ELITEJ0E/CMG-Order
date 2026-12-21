<?php

declare(strict_types=1);

namespace App\Domain\Drawer;

/** What a drawer session's movement was: its log, as the till's drawer history shows it (the prototype's g13). */
enum MovementKind: string
{
    /** The cash put in at opening. */
    case OpeningFloat = 'opening_float';
    /** Cash added to the drawer since (change money). */
    case FloatAdded = 'float_added';
    /** Cash taken out to the safe. */
    case CashPickup = 'cash_pickup';
    /** The drawer opened without a sale, with its reason; no cash moves. */
    case NoSale = 'no_sale';
    /** The drawer counted and closed: the amount is what was counted. */
    case Count = 'count';
}
