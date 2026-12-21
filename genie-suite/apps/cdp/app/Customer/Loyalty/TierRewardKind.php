<?php

namespace App\Customer\Loyalty;

/**
 * A tier's rewards (HITL 40): each a Voucher the loyalty engine gives a Member on the tier, once in its time.
 */
enum TierRewardKind: string
{
    /** On reaching the tier: once each time a Member moves up to it. */
    case Up = 'up';

    /** In the Member's birthday month: once a year. */
    case Birthday = 'birthday';

    /** Each month, from the 1st: once a month. */
    case Monthly = 'monthly';
}
