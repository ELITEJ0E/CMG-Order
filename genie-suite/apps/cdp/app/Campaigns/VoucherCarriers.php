<?php

namespace App\Campaigns;

use App\Automations\Automation;
use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\BusinessDay;
use Illuminate\Support\Collection;

/**
 * The Campaigns and Automations that give each Voucher (HITL 104; prototype v1.1 `voucher-data.js` `carriers`): the
 * Customer API's Vouchers read them only through here (ADR-025), for a Voucher's stage (Ready, Scheduled, Running),
 * its page's links and its Campaigns tab.
 */
final readonly class VoucherCarriers
{
    /**
     * By Voucher ID, every Campaign launched with it (a draft is not), the latest first, then every Automation that
     * gives it, on or off. A Voucher nothing gives is left out.
     *
     * @param  list<int>  $voucherIds
     * @return array<int, list<VoucherCarrier>>
     */
    public function of(array $voucherIds): array
    {
        if ($voucherIds === []) {
            return [];
        }

        $campaigns = Campaign::query()->whereIn('voucher_id', $voucherIds)->where('status', '!=', CampaignStatus::Draft)->latest('id')->get();
        $automations = Automation::query()->whereIn('voucher_id', $voucherIds)->orderBy('id')->get();
        /** @var Collection<int, Collection<int, Broadcast>> $sends */
        $sends = Broadcast::query()->whereIn('campaign_id', $campaigns->modelKeys())
            ->get(['id', 'campaign_id', 'status', 'send_at', 'follow_up', 'offer_issue_id'])
            ->groupBy('campaign_id');
        /** @var Collection<string, Collection<int, int>> $runIssues */
        $runIssues = AutomationRun::query()->whereIn('automation_id', $automations->modelKeys())->whereIn('voucher_id', $voucherIds)
            ->whereNotNull('offer_issue_id')
            ->get(['automation_id', 'voucher_id', 'offer_issue_id'])
            ->groupBy(fn (AutomationRun $run): string => $run->automation_id.':'.$run->voucher_id)
            ->map(fn (Collection $runs): Collection => $runs->pluck('offer_issue_id'));

        $carriers = [];

        foreach ($campaigns as $campaign) {
            $carriers[(int) $campaign->voucher_id][] = self::campaign($campaign, $sends->get($campaign->id, collect()));
        }

        foreach ($automations as $automation) {
            $carriers[(int) $automation->voucher_id][] = new VoucherCarrier(
                kind: 'automation',
                id: $automation->id,
                name: $automation->name,
                status: $automation->isActive() ? 'on' : 'off',
                timing: null,
                repeat: null,
                live: $automation->isActive(),
                startsOn: null,
                issueIds: array_map('intval', $runIssues->get($automation->id.':'.$automation->voucher_id, collect())->values()->all()),
            );
        }

        return $carriers;
    }

    /**
     * Whether any Campaign, a draft too, or any Automation or Automation run names the Voucher: Delete Draft leaves
     * it then (VC-14).
     */
    public function name(int $voucherId): bool
    {
        return Campaign::query()->where('voucher_id', $voucherId)->exists()
            || Automation::query()->where('voucher_id', $voucherId)->exists()
            || AutomationRun::query()->where('voucher_id', $voucherId)->exists();
    }

    /**
     * @param  Collection<int, Broadcast>  $sends
     */
    private static function campaign(Campaign $campaign, Collection $sends): VoucherCarrier
    {
        $live = in_array($campaign->status, [CampaignStatus::Scheduled, CampaignStatus::Running, CampaignStatus::Paused], true);
        $firstSend = $campaign->timing === CampaignTiming::SelfPromote ? $campaign->starts_on
            : $sends->whereNull('follow_up')->where('status', BroadcastStatus::Scheduled)->min('send_at');

        return new VoucherCarrier(
            kind: 'campaign',
            id: $campaign->id,
            name: $campaign->name,
            status: $campaign->status->value,
            timing: $campaign->timing?->value,
            repeat: $campaign->repeat?->value,
            live: $live,
            startsOn: $campaign->status === CampaignStatus::Scheduled && $firstSend !== null ? BusinessDay::on($firstSend)->toDateString() : null,
            issueIds: array_values(array_map('intval', $sends->pluck('offer_issue_id')->filter()->unique()->all())),
        );
    }
}
