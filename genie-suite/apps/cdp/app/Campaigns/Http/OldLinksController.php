<?php

namespace App\Campaigns\Http;

use App\Broadcasting\Broadcast;
use Illuminate\Http\RedirectResponse;

/**
 * Old links to a send's own page (slice 9's `/broadcasts/{id}`; the midfi's under its Campaign), which prototype v1.1
 * does not have (K10): a Campaign's send is on its Campaign's page, an Automation run's on its Automation's.
 */
final class OldLinksController
{
    public function broadcast(Broadcast $broadcast): RedirectResponse
    {
        if ($broadcast->campaign_id !== null) {
            return to_route('campaigns.show', $broadcast->campaign_id);
        }

        $broadcast->load('automationRun');

        return to_route('automations.show', $broadcast->automationRun->automation_id);
    }
}
