<?php

namespace App\Customer\Referrals;

/**
 * How far a referral got. A pending one past its last day is read as expired: nothing changes in the row.
 */
enum ReferralStatus: string
{
    /** The friend joined with the code, and has not placed a qualifying first order yet. */
    case Pending = 'pending';

    /** A check against referring oneself stopped it when the friend joined: it never rewards. */
    case Blocked = 'blocked';

    /** The friend's first order qualified: each side was given its reward, or why not is recorded. */
    case Rewarded = 'rewarded';

    /** The qualifying order was voided, or refunded below the minimum, after it rewarded: the rewards were taken back. */
    case TakenBack = 'taken_back';
}
