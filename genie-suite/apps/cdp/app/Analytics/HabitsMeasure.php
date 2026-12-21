<?php

namespace App\Analytics;

/**
 * An Ordering Habits figure with a page of its own (CDP hi-fi v1.0 `member-orders.html`, `orders-per-member.html`,
 * `visit-cadence.html`, `repeat-rate.html`; HITL 3 group A, A4), by its page's name. Member Orders is Member
 * Contribution's figure and reads its reading; the other three are brand-wide, over every Member who ordered.
 */
enum HabitsMeasure: string
{
    case MemberOrders = 'member-orders';
    case OrdersPerMember = 'orders-per-member';
    case VisitCadence = 'visit-cadence';
    case RepeatRate = 'repeat-rate';

    /**
     * Its own line first, then the ones Compare with can set beside it (each prototype page's `compares`).
     *
     * @return list<string>
     */
    public function lines(): array
    {
        return match ($this) {
            self::MemberOrders => ['memberOrders'],
            self::OrdersPerMember => ['ordersPerMember', 'memberOrders', 'uniqueMembers'],
            self::VisitCadence => ['cadence'],
            self::RepeatRate => ['repeatRate', 'repeatMembers', 'uniqueMembers'],
        };
    }

    /**
     * Its breakdown's tabs: the Member's tier and preferred order channel, as their profile has them on the as-of date.
     *
     * @return list<string>
     */
    public function parts(): array
    {
        return ['tier', 'channel'];
    }
}
