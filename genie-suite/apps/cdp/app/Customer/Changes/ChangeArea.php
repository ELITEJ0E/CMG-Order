<?php

namespace App\Customer\Changes;

/**
 * The Change Log's areas (HITL 64): what part of the CDP a staff change was to. Each action adds its own when it
 * starts writing to the log (group B, B1 to B5).
 */
enum ChangeArea: string
{
    /** Vouchers: their terms, state and settings, and test sends (HITL 63). */
    case Vouchers = 'vouchers';

    /** Points-to-voucher's Rewards. */
    case Rewards = 'rewards';

    /** Segments: their rules, and archiving. */
    case Segments = 'segments';

    /** Campaigns, their Broadcasts, and Automations. */
    case Campaigns = 'campaigns';

    /** Messaging settings, Test Phones and SMS templates. */
    case Messaging = 'messaging';

    /** Loyalty Rules: each programme version saved. */
    case Loyalty = 'loyalty';

    /** Points adjusted by staff on a Member's profile. */
    case Points = 'points';

    /** Import Members (HITL 60). */
    case Imports = 'imports';

    /** Referral Rules (D5). */
    case Referrals = 'referrals';

    /** Banners and Pop-ups (D6). */
    case Content = 'content';

    /**
     * The areas that are the Mobile App's alone: a Tenant without it reads none of their changes. (Of Content, its
     * banners are; a pop-up may be on the Mini Program.)
     *
     * @return list<self>
     */
    public static function mobileApp(): array
    {
        return [self::Vouchers, self::Rewards, self::Referrals];
    }
}
