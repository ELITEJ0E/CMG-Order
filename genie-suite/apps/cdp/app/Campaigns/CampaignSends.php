<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;

/**
 * A Campaign's sends, for All Members' View N Failed Members (CP-27; prototype v1.1 `campaign-page.js` `failReasons`):
 * the Customer API's Members read a Campaign only through here (ADR-025).
 */
final readonly class CampaignSends
{
    /**
     * The Tenant's Campaign's name and its Broadcasts' IDs, or null when the Tenant has no such Campaign.
     *
     * @return array{name: string, sends: list<int>}|null
     */
    public function of(int $campaignId): ?array
    {
        $campaign = Campaign::query()->find($campaignId, ['id', 'name']);

        if ($campaign === null) {
            return null;
        }

        /** @var list<int> $sends */
        $sends = Broadcast::query()->where('campaign_id', $campaign->id)->pluck('id')->all();

        return ['name' => $campaign->name, 'sends' => $sends];
    }
}
