<?php

namespace App\Services\Members;

use App\Services\Breakdown\BreakdownDimension;

/**
 * The Members measures with a page of their own (hi-fi v0.1
 * `active-members`, `new-members`, `member-retention-rate`,
 * `members-at-risk`), by their address under /members.
 */
enum MemberMeasure: string
{
    case ActiveMembers = 'active-members';
    case NewMembers = 'new-members';
    case MemberRetentionRate = 'member-retention-rate';
    case MembersAtRisk = 'members-at-risk';

    /** The measure's id in `MemberKpis` and the frontend's measure registry. */
    public function metricId(): string
    {
        return match ($this) {
            self::ActiveMembers => 'activeMembers',
            self::NewMembers => 'newMembers',
            self::MemberRetentionRate => 'memberRetentionRate',
            self::MembersAtRisk => 'membersAtRisk',
        };
    }

    /**
     * The breakdown's segments, in order. Members at Risk has the Recency
     * Distribution instead, as drawn.
     *
     * @return list<BreakdownDimension>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::MembersAtRisk => [],
            default => [BreakdownDimension::Outlet, BreakdownDimension::JoinedThrough],
        };
    }

    /**
     * The measures its trend can be set beside, in the order of the Compare
     * with boxes (hi-fi v1.2 `.m1-compare`): ids in `MemberKpis`, and
     * `orders`, every order a day at a time (`SalesKpis::dailyOrders`).
     *
     * @return list<string>
     */
    public function compareWith(): array
    {
        return match ($this) {
            self::ActiveMembers => ['newMembers'],
            self::NewMembers => ['orders'],
            default => [],
        };
    }
}
