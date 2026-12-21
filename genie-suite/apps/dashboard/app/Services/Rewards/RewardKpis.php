<?php

namespace App\Services\Rewards;

use App\Data\Rewards\MonthPointData;
use App\Data\Rewards\RewardNotesData;
use App\Data\Shared\MetricData;
use App\Data\Shared\TrendInterval;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\TrendPoints;
use App\Services\Dashboard\TrendSeries;
use App\Services\Members\MemberScope;

/**
 * The Rewards page's four KPI cards (hi-fi v0.1 `#rewards`), each with the
 * comparison period: are members worth what their rewards cost?
 *
 * - Member Sales Share: members' net sales as a share of all net sales
 *   (mart_daily_sales_by_customer_segment).
 * - Member AOV Uplift: a member order's average value against a non-member
 *   order's, as an uplift; its trend line is the 12 months to the period's.
 * - Reward Cost: the value of the points members redeemed as a share of
 *   member net sales (mart_daily_member_orders_by_outlet), a point at
 *   RewardKpis::pointValue().
 * - Points Outstanding: the points members hold unredeemed, at their value,
 *   as of the end of the period (mart_daily_points_outstanding_by_tier);
 *   beside it, the points. A balance is the member's, not an outlet's, so
 *   the outlet filter does not narrow it.
 */
class RewardKpis
{
    /** Months on Member AOV Uplift's trend line. */
    public const UPLIFT_MONTHS = 12;

    /** Members' and non-members' net sales and orders, from the segment mart. */
    private const SEGMENT_AGGREGATES = [
        'memberNet' => "COALESCE(SUM(net_sales) FILTER (WHERE segment = 'member'), 0)",
        'memberOrders' => "COALESCE(SUM(total_orders) FILTER (WHERE segment = 'member'), 0)",
        'guestNet' => "COALESCE(SUM(net_sales) FILTER (WHERE segment <> 'member'), 0)",
        'guestOrders' => "COALESCE(SUM(total_orders) FILTER (WHERE segment <> 'member'), 0)",
    ];

    public function __construct(
        private readonly TrendSeries $trendSeries,
        private readonly MartQuery $martQuery,
    ) {}

    /** A point's value in ringgit. */
    public static function pointValue(): float
    {
        return 1 / max(1, (int) config('dashboard.points_per_ringgit'));
    }

    /**
     * Uplift in percent of a member order's average value over a non-member order's; null without either.
     */
    public static function uplift(float $memberNet, float $memberOrders, float $guestNet, float $guestOrders): ?float
    {
        if ($memberOrders <= 0 || $guestOrders <= 0 || $guestNet <= 0) {
            return null;
        }

        return (($memberNet / $memberOrders) / ($guestNet / $guestOrders) - 1) * 100;
    }

    /**
     * @return array{metrics: array{memberSalesShare: MetricData, memberAovUplift: MetricData, rewardCost: MetricData, pointsOutstanding: MetricData}, notes: RewardNotesData}
     */
    public function for(DashboardFilters $filters): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->load($filters));
    }

    private function load(DashboardFilters $filters): array
    {
        $filters = MemberScope::of($filters);
        // A point a day whatever the period, as on Members (HITL 34 b).
        $days = $this->trendSeries->daily($filters);
        $segments = $this->trendSeries->sums($days, Mart::DailySalesByCustomerSegment, $filters, self::SEGMENT_AGGREGATES);
        $balances = $this->trendSeries->snapshots($days, Mart::DailyPointsOutstanding, $filters, [
            'points' => 'COALESCE(SUM(points_outstanding), 0)',
        ]);
        $held = $balances['current']['points'];
        $heldBefore = $balances['previous']['points'] ?? null;
        $value = fn (array $byDay) => array_map(fn (float $points) => $points * self::pointValue(), $byDay);

        return [
            'metrics' => [
                'memberSalesShare' => $this->memberSalesShare($segments, $days),
                'memberAovUplift' => $this->memberAovUplift($segments, $filters),
                'rewardCost' => $this->rewardCost($filters, $days),
                'pointsOutstanding' => $held === [] ? MetricData::none() : $days->metric(
                    end($held) * self::pointValue(),
                    $heldBefore === null || $heldBefore === [] ? null : end($heldBefore) * self::pointValue(),
                    $value($held),
                    $heldBefore === null ? null : $value($heldBefore),
                ),
            ],
            'notes' => new RewardNotesData(pointsOutstanding: $held === [] ? null : (int) end($held)),
        ];
    }

    /**
     * @param  array{current: array<string, array<int, float>>, previous: array<string, array<int, float>>|null}  $segments
     */
    private function memberSalesShare(array $segments, TrendPoints $days): MetricData
    {
        $share = fn (float $member, float $guest) => $member + $guest > 0 ? $member / ($member + $guest) * 100 : null;
        $total = fn (array $maps) => $share(array_sum($maps['memberNet']), array_sum($maps['guestNet']));
        $daily = fn (array $maps) => TrendSeries::combine(
            [$maps['memberNet'], $maps['guestNet']],
            fn (float $member, float $guest) => $share($member, $guest) ?? 0.0,
        );
        $previous = $segments['previous'];

        return $days->metric(
            $total($segments['current']),
            $previous === null ? null : $total($previous),
            $daily($segments['current']),
            $previous === null ? null : $daily($previous),
        );
    }

    /**
     * @param  array{current: array<string, array<int, float>>, previous: array<string, array<int, float>>|null}  $segments
     */
    private function memberAovUplift(array $segments, DashboardFilters $filters): MetricData
    {
        $uplift = fn (array $maps) => self::uplift(
            array_sum($maps['memberNet']),
            array_sum($maps['memberOrders']),
            array_sum($maps['guestNet']),
            array_sum($maps['guestOrders']),
        );
        $previous = $segments['previous'];

        return MetricData::of(
            $uplift($segments['current']),
            $previous === null ? null : $uplift($previous),
            array_map(fn (MonthPointData $point) => $point->value, $this->monthlyUplift($filters)),
            interval: TrendInterval::Month,
        );
    }

    /**
     * Member AOV Uplift for each of the 12 months to the end of the period's,
     * the last running to the period's end; a month with no orders on either
     * side is left out.
     *
     * @return list<MonthPointData>
     */
    public function monthlyUplift(DashboardFilters $filters, int $months = self::UPLIFT_MONTHS): array
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return [];
        }

        $end = $range['end']->copy()->endOfDay();
        $start = $end->copy()->startOfMonth()->subMonths($months - 1);
        $selects = collect(self::SEGMENT_AGGREGATES)
            ->map(fn (string $expression, string $alias) => "{$expression} as \"{$alias}\"")
            ->implode(', ');

        $rows = $this->martQuery
            ->builder(Mart::DailySalesByCustomerSegment, MemberScope::of($filters), DateWindow::range($start, $end))
            ->selectRaw("to_char(business_date, 'YYYY-MM') as month, {$selects}")
            ->groupByRaw("to_char(business_date, 'YYYY-MM')")
            ->orderBy('month')
            ->toBase()
            ->get();

        $uplift = [];

        foreach ($rows as $row) {
            $value = self::uplift((float) $row->memberNet, (float) $row->memberOrders, (float) $row->guestNet, (float) $row->guestOrders);

            if ($value !== null) {
                $uplift[] = new MonthPointData(month: (string) $row->month, value: $value);
            }
        }

        return $uplift;
    }

    private function rewardCost(DashboardFilters $filters, TrendPoints $days): MetricData
    {
        $sums = $this->trendSeries->sums($days, Mart::DailyMemberOrders, $filters, [
            'redeemed' => 'COALESCE(SUM(points_redeemed), 0)',
            'net' => 'COALESCE(SUM(net_sales), 0)',
        ]);
        $cost = fn (float $redeemed, float $net) => $net > 0 ? $redeemed * self::pointValue() / $net * 100 : null;
        $total = fn (array $maps) => $cost(array_sum($maps['redeemed']), array_sum($maps['net']));
        $daily = fn (array $maps) => TrendSeries::combine(
            [$maps['redeemed'], $maps['net']],
            fn (float $redeemed, float $net) => $cost($redeemed, $net) ?? 0.0,
        );
        $previous = $sums['previous'];

        return $days->metric(
            $total($sums['current']),
            $previous === null ? null : $total($previous),
            $daily($sums['current']),
            $previous === null ? null : $daily($previous),
        );
    }
}
