<?php

namespace App\Customer\Referrals;

/**
 * A check against a Member referring themselves (CDP hi-fi v1.0 `referral-rules.html`, Block duplicate referrals
 * with). The prototype's third, the same payment card, is not offered: the CDP is sent no card's details.
 */
enum ReferralCheck: string
{
    /** The number was a Member's before, one who was anonymised: a number brings in one referral, ever. */
    case Phone = 'phone';

    /** The phone the friend joins on is one the referrer uses the app on, or one another referral joined on. */
    case Device = 'device';
}
