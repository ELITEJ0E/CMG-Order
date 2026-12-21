<?php

declare(strict_types=1);

namespace App\Domain\Reason;

/**
 * The reason lists a device picks from (the prototype's `REASONS`, `K10WHY` and `RSN45`). Each Tenant keeps its own
 * texts for each kind.
 */
enum ReasonKind: string
{
    /** Voiding a sent line or an unpaid order, and changing a line on a part-paid order (`REASONS.void`). */
    case Void = 'void';
    /** Refunding a paid order or one paid part (the prototype reuses `REASONS.void`). */
    case Refund = 'refund';
    /** Cancelling an order not yet paid (`REASONS.cancel`). */
    case Cancel = 'cancel';
    /** Opening the drawer with no sale (`REASONS.drawer`). */
    case OpenDrawer = 'open_drawer';
    /** Adding float to the drawer (`RSN45.float`). */
    case AddFloat = 'add_float';
    /** Taking cash out of the drawer (`RSN45["pickup-cash"]`). */
    case CashPickup = 'cash_pickup';
    /** A drawer count that does not match (`RSN45["p45-count"]`). */
    case Variance = 'variance';
    /** Recording a card or e-wallet payment taken while the terminal or network was down (`REASONS.offline`). */
    case OfflinePayment = 'offline_payment';
    /** Rejecting an online order (`K10WHY`). */
    case OnlineReject = 'online_reject';
    /** Closing the business day with checks still open. */
    case CloseBusinessDay = 'close_business_day';
}
