<?php

namespace App\Customer\Moments;

/**
 * What happened to a Member that an Automation can act on (slice 10, D12; K8a).
 */
enum MomentKind: string
{
    /** Signed up, at the till or in the mini program; once per Member. */
    case Joined = 'joined';

    /** Their first Visit; once per Member, even if that order is voided later. */
    case FirstVisit = 'first_visit';

    /** Their own edit in the app completed their profile (K8a); once per Member. */
    case ProfileCompleted = 'profile_completed';

    /**
     * Their birthday; on 28 February in the years without a 29th for those born on it. Written up to 60 days ahead
     * (K8a), so an Automation can fire before it; a birthday changed since no longer holds.
     */
    case Birthday = 'birthday';

    /**
     * The first day of their birthday month (ADR-041). No longer written (K8a): the birthday trigger's *1st of the
     * birthday month* reads the birthday itself. Kept for the Moments written before.
     */
    case BirthdayMonth = 'birthday_month';

    /** Some of their points expire that day (K8a): one a Member a day, written up to 60 days ahead. */
    case PointsExpiring = 'points_expiring';

    /** Moved up to a higher tier (K8a), the tier in its detail: by an order, or by staff. */
    case TierUp = 'tier_up';

    /** Entered Lapsing: quiet for more than 2× their Usual Gap (D2). */
    case Lapsed = 'lapsed';
}
