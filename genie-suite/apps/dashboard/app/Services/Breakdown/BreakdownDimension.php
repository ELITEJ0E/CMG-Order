<?php

namespace App\Services\Breakdown;

/**
 * What a measure page's breakdown splits the measure by: the segments of its
 * switch, by their value in the page's props.
 */
enum BreakdownDimension: string
{
    case Outlet = 'outlets';
    case Channel = 'channels';
    case OrderType = 'order-types';
    case Category = 'categories';
    case Item = 'items';
    /** The channel of a member's first order (mart_members), Members' measures only. */
    case JoinedThrough = 'joined-through';
    /** The loyalty tier a member held (on the day of the order, or of the balance), Rewards' measures only. */
    case Tier = 'tiers';

    /** The column a row is grouped by, in every mart that carries it. */
    public function keyColumn(): string
    {
        return match ($this) {
            self::Outlet => 'outlet_id',
            self::Channel => 'channel',
            self::OrderType => 'order_type',
            self::Category => 'category_name',
            self::Item => 'product_id',
            self::JoinedThrough => 'joined_through',
            self::Tier => 'tier',
        };
    }

    /** The SQL for a row's display name; the key itself when the mart has none. */
    public function labelExpression(): string
    {
        return match ($this) {
            self::Outlet => 'MAX(outlet_name)',
            self::Channel => 'MAX(channel_display)',
            self::OrderType => 'MAX(order_type_display)',
            self::Category => 'MAX(category_name)',
            self::Item => 'COALESCE(MAX(product_name), product_id)',
            self::JoinedThrough => 'MAX(joined_through)',
            self::Tier => 'INITCAP(MAX(tier))',
        };
    }
}
