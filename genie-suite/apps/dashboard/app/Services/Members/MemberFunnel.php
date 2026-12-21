<?php

namespace App\Services\Members;

use App\Data\Members\FunnelStageData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;

/**
 * The Members Acquisition Funnel (hi-fi v0.1 `#members`) for the period, by
 * the outlets in scope:
 *
 * - Guest Orders: every complete order, before a mobile number or email is
 *   entered (mart_daily_sales_by_customer_segment, both segments).
 * - Member Orders: the orders a member is linked to.
 * - Unique Members: the members behind them.
 * - App Users: of those, the members with a Mini Program order; the warehouse
 *   has no app logins, so an order through the app stands for one.
 * - Reward Redeemers: of the app users, those who redeemed points on an order.
 *
 * Each stage carries the share of the stage before that reached it, but for
 * Unique Members, whose stage before counts orders, not people.
 */
class MemberFunnel
{
    /**
     * The canonical channels of an order placed through the Mini Program: Genie's and Hungry House's (mobile_web), and
     * EIOS's own (mobile). Both are labelled "Mini Program".
     */
    public const MINI_PROGRAM_CHANNELS = ['mobile_web', 'mobile'];

    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * @return list<FunnelStageData> empty when the period has no orders
     */
    public function for(DashboardFilters $filters): array
    {
        $orders = (int) $this->martQuery
            ->builder(Mart::DailySalesByCustomerSegment, $filters)
            ->sum('total_orders');

        if ($orders === 0) {
            return [];
        }

        $byMember = $this->martQuery
            ->builder(Mart::DailyMemberOrders, $filters)
            ->selectRaw(
                'member_key, SUM(orders) as orders, BOOL_OR(channel IN ('.implode(', ', array_fill(0, count(self::MINI_PROGRAM_CHANNELS), '?')).')) as app_user, BOOL_OR(points_redeemed > 0) as redeemer',
                self::MINI_PROGRAM_CHANNELS,
            )
            ->groupBy('member_key')
            ->toBase();

        $members = $byMember->newQuery()
            ->fromSub($byMember, 'members')
            ->selectRaw('COALESCE(SUM(orders), 0) as orders, COUNT(*) as members, COUNT(*) FILTER (WHERE app_user) as app_users, COUNT(*) FILTER (WHERE app_user AND redeemer) as redeemers')
            ->first();

        $stages = [
            'guestOrders' => $orders,
            'memberOrders' => (int) $members->orders,
            'uniqueMembers' => (int) $members->members,
            'appUsers' => (int) $members->app_users,
            'rewardRedeemers' => (int) $members->redeemers,
        ];

        $funnel = [];
        $before = null;

        foreach ($stages as $key => $value) {
            $funnel[] = new FunnelStageData(
                key: $key,
                value: $value,
                ratePct: $before === null || $before === 0 || $key === 'uniqueMembers' ? null : $value / $before * 100,
            );
            $before = $value;
        }

        return $funnel;
    }
}
