<?php

namespace App\Campaigns;

/**
 * Where a Campaign stands (prototype v1.1, `campaigns.html`'s tabs). Draft, Scheduled and Running follow its
 * Broadcasts; Paused and Ended are staff's, or the window's close (CampaignLifecycle). A send under way shows as
 * Sending on the page, from its Broadcast, not as a state of the Campaign.
 */
enum CampaignStatus: string
{
    /** Saved, not launched: nothing is scheduled or has gone out. */
    case Draft = 'draft';

    /** Launched, and its first send is still to come. */
    case Scheduled = 'scheduled';

    /** Something has gone out: more may follow, and its orders are still being credited (ADR-045). */
    case Running = 'running';

    /** Running, held by staff: nothing more goes out until they resume it. */
    case Paused = 'paused';

    /** Done: ended by staff, or nothing left to send and its window closed. */
    case Ended = 'ended';

    /**
     * Staff's own states, which a Broadcast changing never undoes.
     */
    public function isSettledByStaff(): bool
    {
        return $this === self::Paused || $this === self::Ended;
    }
}
