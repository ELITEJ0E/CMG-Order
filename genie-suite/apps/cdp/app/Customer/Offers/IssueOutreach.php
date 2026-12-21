<?php

namespace App\Customer\Offers;

use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use Illuminate\Support\Collection;

/**
 * The Campaign Broadcast or Automation run that issued each Offer Issue, with a link to it: what an order's page
 * credits (ADR-034) and what a Member's Wallet says each copy came from (slice 15, D3).
 */
final class IssueOutreach
{
    /**
     * @param  Collection<int, OfferIssue>  $issues  keyed by ID
     * @return array<int, array{kind: string, name: string, href: string, wentOutAt: string}>
     */
    public static function of(Collection $issues): array
    {
        if ($issues->isEmpty()) {
            return [];
        }

        $outreach = [];

        foreach (Broadcast::query()->with('campaign')->whereNotNull('campaign_id')->whereIn('offer_issue_id', $issues->keys())->get() as $broadcast) {
            $outreach[$broadcast->offer_issue_id] = [
                'kind' => 'campaign',
                'name' => $broadcast->campaign->name,
                'href' => "/campaigns/{$broadcast->campaign_id}",
                'wentOutAt' => $issues[$broadcast->offer_issue_id]->issued_at->toIso8601String(),
            ];
        }

        foreach (AutomationRun::query()->with('automation')->whereIn('offer_issue_id', $issues->keys())->get() as $run) {
            $outreach[$run->offer_issue_id] = [
                'kind' => 'automation',
                'name' => $run->automation->name,
                'href' => "/automations/{$run->automation_id}",
                'wentOutAt' => $issues[$run->offer_issue_id]->issued_at->toIso8601String(),
            ];
        }

        return $outreach;
    }
}
