<?php

namespace App\Customer\Loyalty;

/**
 * Why a Member's points changed, as each Points Ledger entry says.
 */
enum PointKind: string
{
    /** An order's first points, at the rate stored with them (P2). */
    case Earn = 'earn';

    /** Points spent: as a discount on an order (a confirmed reservation), or on a Reward (slice 13d). */
    case Redeem = 'redeem';

    /** A newer version, void or refund changed what an order should have earned (P2), or its Member (R7). */
    case OrderChange = 'order_change';

    /** A lot reached its expiry day (D3). */
    case Expire = 'expire';

    /** Staff added or took points, with a note. */
    case Adjust = 'adjust';

    /** Points for completing the profile, from the profile offer that reached the Member (slice 13g, D12). */
    case Profile = 'profile';

    /**
     * Points spent on an order given back after its refund or void, to the lots they came from (slice 06b, D4–D6);
     * negative when a newer completion un-voids the order and takes them again.
     */
    case GivenBack = 'given_back';

    /** The balance the Member had in the system the Tenant used before, imported once (HITL 60): one lot. */
    case Opening = 'opening';

    /** A referral's points (D5): to the referrer or the friend who joined, and negative when a void or refund takes them back. */
    case Referral = 'referral';
}
