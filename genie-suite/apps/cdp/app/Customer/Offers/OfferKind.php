<?php

namespace App\Customer\Offers;

/**
 * What a Campaign or an Automation offers (slice 13g, D1).
 */
enum OfferKind: string
{
    /** A copy of a Voucher in each Member's Wallet. */
    case Voucher = 'voucher';

    /** Points for completing the profile, earned by the Member's own edit in the app (D5, D7). */
    case Profile = 'profile';
}
