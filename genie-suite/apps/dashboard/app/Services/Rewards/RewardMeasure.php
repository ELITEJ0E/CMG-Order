<?php

namespace App\Services\Rewards;

use App\Services\Breakdown\BreakdownDimension;

/**
 * The Rewards measures with a page of their own (hi-fi v0.1
 * `member-sales-share`, `member-vs-non-member-order-value`, `reward-cost`,
 * `points-outstanding`), by their address under /rewards.
 */
enum RewardMeasure: string
{
    case MemberSalesShare = 'member-sales-share';
    case MemberAovUplift = 'member-vs-non-member-order-value';
    case RewardCost = 'reward-cost';
    case PointsOutstanding = 'points-outstanding';

    /** The measure's id in `RewardKpis` and the frontend's measure registry. */
    public function metricId(): string
    {
        return match ($this) {
            self::MemberSalesShare => 'memberSalesShare',
            self::MemberAovUplift => 'memberAovUplift',
            self::RewardCost => 'rewardCost',
            self::PointsOutstanding => 'pointsOutstanding',
        };
    }

    /**
     * The breakdown's segments, in order. A balance is a member's, not an
     * outlet's, so Points Outstanding breaks down by tier alone.
     *
     * @return list<BreakdownDimension>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::PointsOutstanding => [BreakdownDimension::Tier],
            default => [BreakdownDimension::Outlet, BreakdownDimension::Tier],
        };
    }

    /** Whether its trend is the 12 months to the period's, as drawn, rather than the period's days. */
    public function monthly(): bool
    {
        return $this === self::MemberAovUplift || $this === self::PointsOutstanding;
    }

    /**
     * The measures its trend can be set beside, in the order of the Compare
     * with boxes (hi-fi v1.2 `.m1-compare`): ids in `RewardKpis`. The
     * prototype also sets Reward Cost beside Redemption Rate and Average
     * Reward Value, and Points Outstanding beside Monthly Member Net Sales,
     * which have no series yet.
     *
     * @return list<string>
     */
    public function compareWith(): array
    {
        return match ($this) {
            self::MemberSalesShare => ['rewardCost'],
            self::RewardCost => ['memberSalesShare'],
            default => [],
        };
    }
}
