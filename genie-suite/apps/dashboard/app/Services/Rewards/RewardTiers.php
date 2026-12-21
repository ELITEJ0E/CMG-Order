<?php

namespace App\Services\Rewards;

use App\Data\Rewards\TierRowData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Members\MemberScope;

/**
 * Rewards' Members by Tier (hi-fi v0.1 `#rewards`), for each tier members
 * hold:
 *
 * - Members as of the end of the period and their share of all members
 *   holding a tier (mart_daily_points_outstanding_by_tier, programme-wide:
 *   a member's tier is not an outlet's).
 * - The tier's share of member net sales in the period, and the value of the
 *   points its members redeemed, with that value's share of the tier's sales
 *   (mart_daily_member_orders_by_outlet, at the tier held on the day of the
 *   order, narrowed by the outlet filter).
 *
 * Members holding no tier are left out. A tier with no members and no sales
 * is left out. Tiers run up the programme's ladder (dim_hh_loyalty_tiers'
 * rank, Bronze first), then by name for a tier outside it.
 */
class RewardTiers
{
    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly TierBalances $tierBalances,
    ) {}

    /**
     * @return list<TierRowData> empty when no member holds a tier
     */
    public function for(DashboardFilters $filters): array
    {
        $filters = MemberScope::of($filters);
        $members = $this->tierBalances->asOfEnd($filters, 'members');
        $orders = $this->martQuery->builder(Mart::DailyMemberOrders, $filters)
            ->where('tier', '<>', '')
            ->selectRaw('tier, COALESCE(SUM(net_sales), 0) as net_sales, COALESCE(SUM(points_redeemed), 0) as points_redeemed')
            ->groupBy('tier')
            ->toBase()
            ->get()
            ->keyBy('tier');

        $tiers = array_values(array_filter(
            array_unique([...array_keys($members), ...$orders->keys()->map(fn ($tier) => (string) $tier)->all()]),
            fn (string $tier) => ($members[$tier] ?? 0) > 0 || (float) ($orders[$tier]->net_sales ?? 0) > 0,
        ));

        if ($tiers === []) {
            return [];
        }

        $tiers = $this->tierBalances->ladder($filters, $tiers);

        $totalMembers = array_sum($members);
        $totalSales = (float) $orders->sum(fn ($row) => (float) $row->net_sales);

        return array_map(function (string $tier) use ($members, $orders, $totalMembers, $totalSales) {
            $sales = (float) ($orders[$tier]->net_sales ?? 0);
            $cost = (float) ($orders[$tier]->points_redeemed ?? 0) * RewardKpis::pointValue();

            return new TierRowData(
                key: $tier,
                name: mb_convert_case($tier, MB_CASE_TITLE),
                members: $members[$tier] ?? 0,
                baseSharePct: $totalMembers > 0 ? ($members[$tier] ?? 0) / $totalMembers * 100 : 0.0,
                salesSharePct: $totalSales > 0 ? $sales / $totalSales * 100 : null,
                rewardCost: $cost,
                rewardCostPct: $sales > 0 ? $cost / $sales * 100 : null,
            );
        }, $tiers);
    }
}
