<?php

namespace App\Campaigns\Http;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignTiming;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Vouchers\VoucherWallets;
use App\Messaging\MessageChannel;
use App\Segments\Segment;
use Illuminate\Database\Eloquent\Collection;

/**
 * All Campaigns (CDP prototype v1.1 `campaigns.html`; K7): every Campaign, drafts included, a row each with what it is
 * (status, goal, type, Segment, Voucher, channels, the days it runs) and, all time, Sent from the app's own Deliveries
 * and the rest from the warehouse as of the last Closed Day. A Tenant's Campaigns are few, so the page holds them all
 * and tabs, searches, filters and sorts them itself.
 */
final readonly class CampaignList
{
    public function __construct(private Results $results, private BroadcastMessages $messages, private VoucherWallets $wallets) {}

    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        /** @var Collection<int, Campaign> $campaigns */
        $campaigns = Campaign::query()
            ->with(['broadcasts' => fn ($query) => $query->with('segment')->orderBy('send_at')->orderBy('id')])
            ->orderByDesc('id')
            ->get();
        $plans = $campaigns->mapWithKeys(fn (Campaign $campaign): array => [$campaign->id => $campaign->draft === null ? null : CampaignPlan::fromArray($campaign->draft)]);
        $draftSegments = Segment::query()->whereIn('id', $plans->filter()->map(fn (CampaignPlan $plan): ?int => $plan->segmentId)->filter()->values()->all())->get()->keyBy('id');
        $vouchers = $this->wallets->names($campaigns->pluck('voucher_id')->filter()->map(fn (mixed $id): int => (int) $id)->values()->all());
        $sent = $this->sent($campaigns);
        $selfPromote = $campaigns->filter(fn (Campaign $campaign): bool => $campaign->timing === CampaignTiming::SelfPromote)
            ->mapWithKeys(fn (Campaign $campaign): array => [$campaign->id => (int) round((float) ($campaign->promotion_spend ?? 0) * 100)])->all();

        return [
            'campaigns' => $campaigns->map(function (Campaign $campaign) use ($plans, $draftSegments, $vouchers, $sent): array {
                $plan = $plans[$campaign->id];
                $sends = $campaign->broadcasts->whereNull('follow_up');
                $first = $sends->first(fn (Broadcast $send): bool => $send->started_at !== null) ?? $sends->first();
                $segment = $sends->last()?->segment ?? ($plan?->segmentId === null ? null : $draftSegments->get($plan->segmentId));
                $channels = $first?->channels?->map(fn (MessageChannel $channel): string => $channel->value)->values()->all()
                    ?? array_map(fn (MessageChannel $channel): string => $channel->value, $plan->channels ?? []);
                $runs = CampaignPage::runs($campaign, $campaign->broadcasts);

                return [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'status' => $campaign->status->value,
                    'goal' => $campaign->goal->value,
                    'timing' => $campaign->timing?->value,
                    'repeat' => $campaign->repeat?->value,
                    'segment' => $segment?->displayName(),
                    // All Campaigns filters by it (`?segment=`, a Segment's Used In).
                    'segmentId' => $segment?->id,
                    'voucher' => $campaign->voucher_id === null ? null : ($vouchers[$campaign->voucher_id] ?? __('Voucher :id', ['id' => $campaign->voucher_id])),
                    'channels' => $channels,
                    'from' => $runs['from'] ?? null,
                    'until' => $runs['until'] ?? null,
                    'sent' => $sent[$campaign->id] ?? null,
                ];
            })->values()->all(),
            'figures' => fn (): array => $this->results->campaignList($campaigns->modelKeys(), $selfPromote),
            'can' => CampaignsController::can(),
        ];
    }

    /**
     * The messages each Campaign's sends have sent on any channel, live from the Deliveries, by Campaign ID.
     *
     * @param  Collection<int, Campaign>  $campaigns
     * @return array<int, int>
     */
    private function sent(Collection $campaigns): array
    {
        $started = $campaigns->flatMap(fn (Campaign $campaign) => $campaign->broadcasts)
            ->reject(fn (Broadcast $send): bool => in_array($send->status, [BroadcastStatus::Scheduled, BroadcastStatus::Cancelled], true));
        $progress = $this->messages->progress($started->map(fn (Broadcast $send): int => $send->id)->values()->all());
        $sent = [];

        foreach ($started as $send) {
            $sent[$send->campaign_id] = ($sent[$send->campaign_id] ?? 0) + ($progress[$send->id]['sent'] ?? 0);
        }

        return $sent;
    }
}
