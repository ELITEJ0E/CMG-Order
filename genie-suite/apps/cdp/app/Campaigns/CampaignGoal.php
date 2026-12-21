<?php

namespace App\Campaigns;

use App\Automations\AutomationTrigger;

/**
 * What a Campaign is for (prototype v1.1, `campaigns-data.js` GOALS and NONGOALS): it chooses what the builder fills
 * in and how the Campaign's Goal Result is judged. Picked first, changeable while it is a draft.
 */
enum CampaignGoal: string
{
    case WinBack = 'win_back';
    case FirstTimers = 'first_timers';
    case Regulars = 'regulars';
    case QuietTime = 'quiet_time';
    case AverageSpend = 'average_spend';
    case MenuItem = 'menu_item';
    case OneOutlet = 'one_outlet';
    case Festive = 'festive';
    case SignUps = 'sign_ups';
    case Announcement = 'announcement';
    case Scratch = 'scratch';

    /**
     * Sign-ups are grown with a Voucher code shared outside the CDP: no message goes out (`signups`, `promo: true`).
     */
    public function isSelfPromote(): bool
    {
        return $this === self::SignUps;
    }

    /**
     * The Automation trigger that serves the same goal (`GOAL_AUTO`): Win Back is the Lapsed member Automation's,
     * First-Timers the After first order one's. A Campaign with the goal counts Members the Automation messaged in its
     * 14-day overlap (K8b), and Add Campaign says the Automation already covers it.
     */
    public function automationTrigger(): ?AutomationTrigger
    {
        return match ($this) {
            self::WinBack => AutomationTrigger::Lapsed,
            self::FirstTimers => AutomationTrigger::FirstOrder,
            default => null,
        };
    }
}
