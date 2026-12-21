<?php

namespace App\Campaigns;

/**
 * How a Campaign goes out (prototype v1.1, the list's Type): once, now or later; on a schedule; or, for sign-ups, not
 * at all, as a Voucher code staff share themselves between two dates.
 */
enum CampaignTiming: string
{
    case Once = 'once';
    case Repeating = 'repeating';
    case SelfPromote = 'self_promote';
}
