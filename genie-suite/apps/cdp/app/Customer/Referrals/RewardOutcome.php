<?php

namespace App\Customer\Referrals;

/**
 * What one side of a referral that qualified was given.
 */
enum RewardOutcome: string
{
    case Given = 'given';

    /** The referrer had their rewarded referrals for the year (the new Member is rewarded all the same). */
    case Capped = 'capped';

    /** It could not be given (the Voucher paused, ended or out of copies, the Member at their limit of it), after trying for RETRY_DAYS. */
    case NotGiven = 'not_given';

    /** The rules gave that side nothing. */
    case None = 'none';
}
