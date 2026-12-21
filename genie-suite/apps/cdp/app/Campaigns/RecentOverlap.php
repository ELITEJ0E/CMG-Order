<?php

namespace App\Campaigns;

use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\Messaging\Messaged;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Members another Campaign with the same goal, or the Automation serving that goal, messaged in the last 14 days
 * (K2d, K8b; prototype v1.1's Frame 3: "a campaign or auto campaign with the same goal"), whom a send leaves out by
 * default: the send counts them as it takes its Snapshot, the builder (K5) as it estimates. Win Back shares its goal with
 * the Lapsed member Automation, First-Timers with After first order (CampaignGoal::automationTrigger). A Campaign
 * started from scratch has no goal to share, and a Campaign's own sends never count: a reminder to the same Segment is
 * the Campaign's to send.
 */
final readonly class RecentOverlap
{
    /** The days a Member stays left out after a same-goal message. */
    public const int DAYS = 14;

    /** Sends that started long before can still be going out (the WhatsApp Daily Limit spreads one over days), so the window on the sends is wider than on the messages. */
    private const int SEND_DAYS = 60;

    public function __construct(private Messaged $messaged) {}

    /**
     * Of these Members, those messaged.
     *
     * @param  list<string>  $memberIds
     * @return list<string>
     */
    public function members(CampaignGoal $goal, ?int $exceptCampaignId, array $memberIds): array
    {
        if ($goal === CampaignGoal::Scratch || $memberIds === []) {
            return [];
        }

        return $this->messaged->members(array_keys($this->sends($goal, $exceptCampaignId)), now()->subDays(self::DAYS), $memberIds);
    }

    /**
     * The Campaign or Automation whose same-goal send started last, to name in the builder, or null for none.
     *
     * @return array{kind: 'campaign'|'automation', id: int, name: string}|null
     */
    public function latest(CampaignGoal $goal, ?int $exceptCampaignId): ?array
    {
        $sends = $goal === CampaignGoal::Scratch ? [] : $this->sends($goal, $exceptCampaignId);
        $sender = $sends === [] ? null : $sends[array_key_first($sends)];

        if ($sender === null) {
            return null;
        }

        [$kind, $id] = $sender;
        $record = $kind === 'campaign' ? Campaign::query()->find($id) : Automation::query()->find($id);

        return $record === null ? null : ['kind' => $kind, 'id' => $record->id, 'name' => $record->name];
    }

    /**
     * The same-goal sends, latest first: each one's Campaign, or the Automation whose run it was.
     *
     * @return array<int, array{0: 'campaign'|'automation', 1: int}>
     */
    private function sends(CampaignGoal $goal, ?int $exceptCampaignId): array
    {
        $trigger = $goal->automationTrigger();

        return Broadcast::query()
            ->leftJoin('campaigns', 'campaigns.id', '=', 'broadcasts.campaign_id')
            ->leftJoin('automation_runs', 'automation_runs.id', '=', 'broadcasts.automation_run_id')
            ->leftJoin('automations', 'automations.id', '=', 'automation_runs.automation_id')
            ->where(fn (Builder $owners) => $owners
                ->where(fn (Builder $campaigns) => $campaigns
                    ->where('campaigns.goal', $goal->value)
                    ->when($exceptCampaignId !== null, fn (Builder $query) => $query->where('broadcasts.campaign_id', '<>', $exceptCampaignId)))
                ->when($trigger !== null, fn (Builder $query) => $query->orWhere('automations.trigger', $trigger?->value)))
            ->whereIn('broadcasts.status', [BroadcastStatus::Sending->value, BroadcastStatus::Sent->value])
            ->where('broadcasts.started_at', '>=', now()->subDays(self::SEND_DAYS))
            ->orderByDesc('broadcasts.started_at')
            ->orderByDesc('broadcasts.id')
            ->get(['broadcasts.id', 'broadcasts.campaign_id', 'automation_runs.automation_id'])
            ->mapWithKeys(fn (Broadcast $send): array => [$send->id => $send->campaign_id !== null
                ? ['campaign', (int) $send->campaign_id]
                : ['automation', (int) $send->getAttribute('automation_id')]])
            ->all();
    }
}
