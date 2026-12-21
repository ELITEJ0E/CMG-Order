<?php

namespace App\Warehouse;

use App\Campaigns\CampaignResult;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Campaign Results from the warehouse (slice 11), for the current Tenant only: one row per Campaign's Broadcast and
 * per Automation run in `cdp_campaign_results`, as of the last Closed Day. The mart holds sums only, so a Campaign's
 * Broadcasts (slice 10b, D12) and an Automation's runs by month add up here; CampaignResult works out the ROI and,
 * for a points offer (slice 13g), what its points cost.
 */
final class CampaignResults
{
    public const MART = 'cdp_campaign_results';

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * A Campaign's results, its Broadcasts' summed, or null until one is in the marts (none went out by their as-of
     * date).
     *
     * @throws TenantNotSet
     */
    public function forCampaign(int $campaignId): ?CampaignResult
    {
        return $this->forCampaigns([$campaignId])->get($campaignId);
    }

    /**
     * @param  list<int>  $campaignIds
     * @return Collection<int, CampaignResult> keyed by Campaign ID, with only the Campaigns in the marts
     *
     * @throws TenantNotSet
     */
    public function forCampaigns(array $campaignIds): Collection
    {
        if ($campaignIds === []) {
            return collect();
        }

        return $this->summed()
            ->addSelect('campaign_id')
            ->whereIn('campaign_id', $campaignIds)
            ->groupBy('campaign_id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->campaign_id => CampaignResult::fromRow($row)]);
    }

    /**
     * Each Automation's results over its runs that went out in the days given (K8c: this month).
     *
     * @param  list<int>  $automationIds
     * @param  array{0: string, 1: string}  $days  from and until, business dates
     * @return Collection<int, CampaignResult> keyed by Automation ID, with only the Automations with runs then
     *
     * @throws TenantNotSet
     */
    public function forAutomations(array $automationIds, array $days): Collection
    {
        if ($automationIds === []) {
            return collect();
        }

        return $this->summed()
            ->addSelect('automation_id')
            ->whereIn('automation_id', $automationIds)
            ->whereBetween('sent_on', $days)
            ->groupBy('automation_id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->automation_id => CampaignResult::fromRow($row)]);
    }

    /**
     * An Automation's results per month its runs went out in, the latest month first.
     *
     * @return Collection<int, array{month: CarbonImmutable, result: CampaignResult}>
     *
     * @throws TenantNotSet
     */
    public function forAutomationByMonth(int $automationId): Collection
    {
        return $this->summed()
            ->selectRaw("to_char(sent_on, 'YYYY-MM') as month")
            ->where('automation_id', $automationId)
            ->groupByRaw("to_char(sent_on, 'YYYY-MM')")
            ->orderByDesc('month')
            ->get()
            ->map(fn (object $row): array => [
                'month' => CarbonImmutable::createFromFormat('!Y-m', $row->month),
                'result' => CampaignResult::fromRow($row),
            ]);
    }

    /**
     * The mart's columns summed, for the caller to group.
     */
    private function summed(): Builder
    {
        // An Automation's runs may differ in their offer: then the sum names none.
        return $this->scoped()->selectRaw(<<<'SQL'
            case when count(distinct coalesce(offer, 'none')) = 1 then max(offer) end as offer,
            sum(vouchers_issued) as vouchers_issued,
            sum(orders) as orders,
            sum(sales) as sales,
            sum(voucher_discount) as voucher_discount,
            sum(cash_voucher_paid) as cash_voucher_paid,
            sum(messaging_cost) as messaging_cost,
            sum(members_reached) as members_reached,
            sum(already_complete) as already_complete,
            sum(completed) as completed,
            sum(points_given) as points_given
            SQL);
    }

    /**
     * @throws TenantNotSet
     */
    private function scoped(): Builder
    {
        return WarehouseDatabase::forTenant(self::MART, $this->tenant->id());
    }
}
