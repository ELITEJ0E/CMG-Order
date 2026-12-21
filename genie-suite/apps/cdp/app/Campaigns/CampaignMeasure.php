<?php

namespace App\Campaigns;

/**
 * A Campaign Performance figure with a page of its own (CDP prototype v1.1 `members-messaged.html`, `response-rate.html`,
 * `attributable-sales.html`, `total-cost.html`, `overall-roi.html`; `campaign-trends.js`; K9), by its page's name.
 */
enum CampaignMeasure: string
{
    case MembersMessaged = 'members-messaged';
    case ResponseRate = 'response-rate';
    case AttributableSales = 'attributable-sales';
    case TotalCost = 'total-cost';
    case OverallRoi = 'overall-roi';

    /**
     * Its breakdown's tabs, in the prototype's order: `channel` (Broadcast Channels), `outreach` (Campaigns), `type`
     * (Campaign Type), `goal` (Goals), `segment` (Segments) and `cost` (Cost Types).
     *
     * @return list<'channel'|'outreach'|'type'|'goal'|'segment'|'cost'>
     */
    public function parts(): array
    {
        return match ($this) {
            self::MembersMessaged => ['channel', 'outreach', 'type', 'segment'],
            self::ResponseRate => ['outreach', 'goal', 'channel', 'type'],
            self::AttributableSales => ['outreach', 'type', 'goal', 'channel'],
            self::TotalCost => ['cost', 'channel', 'outreach', 'type'],
            self::OverallRoi => ['outreach', 'type', 'goal', 'channel'],
        };
    }
}
