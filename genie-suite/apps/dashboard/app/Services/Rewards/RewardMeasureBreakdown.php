<?php

namespace App\Services\Rewards;

use App\Data\Rewards\LiabilityRowData;
use App\Data\Rewards\MonthPointData;
use App\Data\Rewards\RewardCostRowData;
use App\Data\Rewards\SalesShareRowData;
use App\Data\Rewards\UpliftRowData;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Breakdown\MartSums;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Members\MemberScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The Rewards measure pages' tables, for the period and its comparison, from
 * the same marts as the Rewards cards (RewardKpis).
 *
 * - By outlet, sales and orders come from the segment mart; by tier, from
 *   mart_daily_member_orders_by_outlet at the tier the member held on the
 *   day of the order. A tier's non-member side (its share's whole, its
 *   uplift's non-member order) is every non-member order in scope, since a
 *   non-member holds no tier. Members holding no tier are left out.
 * - Points Outstanding's rows are tiers as of the end of the period and of
 *   the comparison, programme-wide.
 * - Rows run by member net sales, most first (Reward Cost's by points
 *   redeemed, as drawn); Points Outstanding's tiers run up the programme's
 *   ladder, as Members by Tier.
 */
class RewardMeasureBreakdown
{
    public function __construct(
        private readonly MartSums $martSums,
        private readonly MartQuery $martQuery,
        private readonly TierBalances $tierBalances,
    ) {}

    /**
     * @return list<SalesShareRowData>
     */
    public function salesShare(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $filters = MemberScope::of($filters);
        $comparison = $filters->comparison();
        $rates = fn (DashboardFilters $scope) => array_map(
            fn (array $row) => $row['net'] > 0 ? $row['memberNet'] / $row['net'] * 100 : null,
            $this->memberSales($scope, $dimension),
        );
        $current = $this->memberSales($filters, $dimension);
        $previous = $comparison === null ? [] : $rates($comparison);
        $total = array_sum(array_column($current, 'memberNet'));
        $rows = [];

        foreach ($current as $key => $row) {
            if ($row['memberNet'] <= 0) {
                continue;
            }

            $rows[] = new SalesShareRowData(
                key: (string) $key,
                name: (string) $row['name'],
                memberNetSales: $row['memberNet'],
                sharePct: $row['memberNet'] / $total * 100,
                ratePct: $row['net'] > 0 ? $row['memberNet'] / $row['net'] * 100 : null,
                previousRatePct: $previous[$key] ?? null,
            );
        }

        usort($rows, fn (SalesShareRowData $a, SalesShareRowData $b) => [$b->memberNetSales, $a->name] <=> [$a->memberNetSales, $b->name]);

        return $rows;
    }

    /**
     * @return list<UpliftRowData>
     */
    public function uplift(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $filters = MemberScope::of($filters);
        $comparison = $filters->comparison();
        $uplifts = fn (DashboardFilters $scope) => array_map(
            fn (array $row) => RewardKpis::uplift($row['memberNet'], $row['memberOrders'], $row['guestNet'], $row['guestOrders']),
            $this->orderValues($scope, $dimension),
        );
        $previous = $comparison === null ? [] : $uplifts($comparison);
        $rows = [];

        foreach ($this->orderValues($filters, $dimension) as $key => $row) {
            if ($row['memberOrders'] <= 0) {
                continue;
            }

            $rows[] = new UpliftRowData(
                key: (string) $key,
                name: (string) $row['name'],
                memberOrderValue: $row['memberNet'] / $row['memberOrders'],
                nonMemberOrderValue: $row['guestOrders'] > 0 ? $row['guestNet'] / $row['guestOrders'] : null,
                upliftPct: RewardKpis::uplift($row['memberNet'], $row['memberOrders'], $row['guestNet'], $row['guestOrders']),
                previousUpliftPct: $previous[$key] ?? null,
                memberNetSales: $row['memberNet'],
            );
        }

        usort($rows, fn (UpliftRowData $a, UpliftRowData $b) => [$b->memberNetSales, $a->name] <=> [$a->memberNetSales, $b->name]);

        return $rows;
    }

    /**
     * @return list<RewardCostRowData>
     */
    public function rewardCost(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        $filters = MemberScope::of($filters);
        $comparison = $filters->comparison();
        $sums = fn (DashboardFilters $scope) => $this->martSums->by(Mart::DailyMemberOrders, $scope, $dimension, [
            'redeemed' => 'SUM(points_redeemed)',
            'net' => 'SUM(net_sales)',
        ], fn (Builder $query) => $query->where($dimension->keyColumn(), '<>', ''));
        $cost = fn (array $row) => $row['net'] > 0 ? $row['redeemed'] * RewardKpis::pointValue() / $row['net'] * 100 : null;
        $previous = $comparison === null ? [] : array_map($cost, $sums($comparison));
        $rows = [];

        foreach ($sums($filters) as $key => $row) {
            if ($row['net'] <= 0 && $row['redeemed'] <= 0) {
                continue;
            }

            $rows[] = new RewardCostRowData(
                key: (string) $key,
                name: (string) $row['name'],
                pointsRedeemed: (int) $row['redeemed'],
                rewardValue: $row['redeemed'] * RewardKpis::pointValue(),
                memberNetSales: $row['net'],
                costPct: $cost($row),
                previousCostPct: $previous[$key] ?? null,
            );
        }

        usort($rows, fn (RewardCostRowData $a, RewardCostRowData $b) => [$b->pointsRedeemed, $a->name] <=> [$a->pointsRedeemed, $b->name]);

        return $rows;
    }

    /**
     * @return list<LiabilityRowData>
     */
    public function liability(DashboardFilters $filters): array
    {
        $comparison = $filters->comparison();
        $current = $this->tierBalances->asOfEnd($filters, 'points_outstanding');
        $previous = $comparison === null ? [] : $this->tierBalances->asOfEnd($comparison, 'points_outstanding');
        $total = array_sum($current);

        if ($total <= 0) {
            return [];
        }

        $rows = [];

        foreach ($current as $tier => $points) {
            if ($points <= 0) {
                continue;
            }

            $rows[] = new LiabilityRowData(
                key: (string) $tier,
                name: mb_convert_case((string) $tier, MB_CASE_TITLE),
                value: $points * RewardKpis::pointValue(),
                sharePct: $points / $total * 100,
                points: $points,
                previousValue: isset($previous[$tier]) && $previous[$tier] > 0 ? $previous[$tier] * RewardKpis::pointValue() : null,
            );
        }

        $order = array_flip($this->tierBalances->ladder($filters, array_map(fn (LiabilityRowData $row) => $row->key, $rows)));
        usort($rows, fn (LiabilityRowData $a, LiabilityRowData $b) => $order[$a->key] <=> $order[$b->key]);

        return $rows;
    }

    /**
     * Points Outstanding's value at the end of each of the 12 months to the
     * period's: the last day the mart holds in the month, and up to the
     * period's end in its last month.
     *
     * @return list<MonthPointData>
     */
    public function monthlyLiability(DashboardFilters $filters, int $months = RewardKpis::UPLIFT_MONTHS): array
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return [];
        }

        $end = $range['end']->copy()->endOfDay();
        $window = DateWindow::range($end->copy()->startOfMonth()->subMonths($months - 1), $end);
        $lastDays = $this->martQuery->builder(Mart::DailyPointsOutstanding, $filters, $window)
            ->selectRaw('MAX(business_date) as day')
            ->groupByRaw("to_char(business_date, 'YYYY-MM')")
            ->toBase()
            ->pluck('day')
            ->map(fn ($day) => Carbon::parse($day)->toDateString())
            ->all();

        if ($lastDays === []) {
            return [];
        }

        return $this->martQuery->builder(Mart::DailyPointsOutstanding, $filters, $window)
            ->whereIn('business_date', $lastDays)
            ->selectRaw("to_char(business_date, 'YYYY-MM') as month, COALESCE(SUM(points_outstanding), 0) as points")
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->toBase()
            ->get()
            ->map(fn (object $row) => new MonthPointData(
                month: (string) $row->month,
                value: (float) $row->points * RewardKpis::pointValue(),
            ))
            ->all();
    }

    /**
     * Member net sales and the net sales they are a share of, by row.
     *
     * @return array<string, array{name: string, memberNet: float, net: float}>
     */
    private function memberSales(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        if ($dimension === BreakdownDimension::Tier) {
            $net = $this->allNetSales($filters);

            return array_map(fn (array $row) => [...$row, 'net' => $net], $this->martSums->by(Mart::DailyMemberOrders, $filters, $dimension, [
                'memberNet' => 'SUM(net_sales)',
            ], fn (Builder $query) => $query->where('tier', '<>', '')));
        }

        return $this->martSums->by(Mart::DailySalesByCustomerSegment, $filters, $dimension, [
            'memberNet' => "SUM(net_sales) FILTER (WHERE segment = 'member')",
            'net' => 'SUM(net_sales)',
        ]);
    }

    /**
     * Member and non-member net sales and orders, by row.
     *
     * @return array<string, array{name: string, memberNet: float, memberOrders: float, guestNet: float, guestOrders: float}>
     */
    private function orderValues(DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        if ($dimension === BreakdownDimension::Tier) {
            $guests = $this->martQuery->builder(Mart::DailySalesByCustomerSegment, $filters)
                ->where('segment', '<>', 'member')
                ->selectRaw('COALESCE(SUM(net_sales), 0) as net, COALESCE(SUM(total_orders), 0) as orders')
                ->toBase()
                ->first();

            return array_map(fn (array $row) => [
                ...$row,
                'guestNet' => (float) ($guests->net ?? 0),
                'guestOrders' => (float) ($guests->orders ?? 0),
            ], $this->martSums->by(Mart::DailyMemberOrders, $filters, $dimension, [
                'memberNet' => 'SUM(net_sales)',
                'memberOrders' => 'SUM(orders)',
            ], fn (Builder $query) => $query->where('tier', '<>', '')));
        }

        return $this->martSums->by(Mart::DailySalesByCustomerSegment, $filters, $dimension, [
            'memberNet' => "SUM(net_sales) FILTER (WHERE segment = 'member')",
            'memberOrders' => "SUM(total_orders) FILTER (WHERE segment = 'member')",
            'guestNet' => "SUM(net_sales) FILTER (WHERE segment <> 'member')",
            'guestOrders' => "SUM(total_orders) FILTER (WHERE segment <> 'member')",
        ]);
    }

    private function allNetSales(DashboardFilters $filters): float
    {
        return (float) $this->martQuery->builder(Mart::DailySalesByCustomerSegment, $filters)->sum('net_sales');
    }
}
