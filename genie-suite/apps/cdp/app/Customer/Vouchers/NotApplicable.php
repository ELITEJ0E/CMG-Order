<?php

namespace App\Customer\Vouchers;

/**
 * Why a Voucher does not apply to an order now (slice 7, D11), which the app shows the customer.
 */
enum NotApplicable: string
{
    /** Before its first valid day. */
    case NotYetValid = 'not_yet_valid';

    /** After its last valid day. */
    case Expired = 'expired';

    /** Not on public holidays, and today is one most of Malaysia's states keep (PublicHolidays). */
    case PublicHoliday = 'public_holiday';

    /** Not on this day of the week, or not at this time of day. */
    case OutsideHours = 'outside_hours';

    /** Not at this outlet. */
    case OutletNotEligible = 'outlet_not_eligible';

    /** Not for this kind of order. */
    case OrderTypeNotEligible = 'order_type_not_eligible';

    /** The amount due is below the minimum spend. */
    case MinSpendNotMet = 'min_spend_not_met';

    /**
     * A discount on menu items, and the order has none of them (ADR-041); or a line-level Voucher, and the order has
     * none of its items (a free item or an item got must be on the order: the CDP adds no line).
     */
    case NoEligibleItems = 'no_eligible_items';

    /**
     * A line-level Voucher, and the order has some of its items but too few units: fewer than 2 for Buy 1 Free 1, fewer
     * than the units bought and got for Buy X Get Y, or a Bundle's item missing.
     */
    case NotEnoughItems = 'not_enough_items';

    /**
     * A line-level Voucher would take nothing off: a Member price or a Bundle price not below what the units are worth
     * on the order, or units that promotions or stacked discounts already took everything off.
     */
    case NothingOff = 'nothing_off';

    /**
     * A discount or a line-level Voucher, and the order has a POS promotion, which the Tenant's Voucher settings do not
     * allow with it.
     */
    case NotWithPromotions = 'not_with_promotions';

    /** The Member has used it as many times as its terms allow in the period (HITL 31). */
    case UseLimitReached = 'use_limit_reached';

    /** It has been used, or is held, as many times as its daily cap allows at this outlet today (HITL 31). */
    case OutletCapReached = 'outlet_cap_reached';

    /** A bonus points Voucher, and the order would earn no points: loyalty is off, or does not earn in the app (HITL 27). */
    case NoPointsEarned = 'no_points_earned';

    /**
     * The Voucher is for some tiers' or Segments' Members, and the Member is not among them now: their tier or
     * Segments changed since they got it.
     */
    case MemberNotEligible = 'member_not_eligible';
}
