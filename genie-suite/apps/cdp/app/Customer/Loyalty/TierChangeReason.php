<?php

namespace App\Customer\Loyalty;

enum TierChangeReason: string
{
    /** An order took the Member's 12-month amount over a threshold, or gave them their first tier. */
    case Reached = 'reached';

    /** The 12-month review: the Member's amount gave another tier. */
    case Review = 'review';

    /** The programme no longer has the Member's tier. */
    case Programme = 'programme';

    /**
     * Staff moved the Member in Change Tier (HITL 62), with the reason they typed: counts as reached today, so orders
     * can move them up from it and the review 12 months on decides after that.
     */
    case Staff = 'staff';
}
