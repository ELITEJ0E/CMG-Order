<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\Query\Builder;

/**
 * The current Tenant's loyalty programme over time (slice 12): its points per day, by Order Channel and what they bought
 * (CDP v1.1 gaps W10), and Members moving between tiers.
 */
final class LoyaltyHistory
{
    public const POINTS = 'cdp_points_daily';

    public const CHANNELS = 'cdp_points_channels_daily';

    public const TIER_MOVES = 'cdp_tier_moves';

    public const TIER_SPANS = 'cdp_member_tier_spans';

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * Points earned, spent, expired and adjusted per day with an entry, and outstanding at the day's end.
     *
     * @throws TenantNotSet
     */
    public function points(): Builder
    {
        return WarehouseDatabase::forTenant(self::POINTS, $this->tenant->id());
    }

    /**
     * Points earned and spent per day and Order Channel (null: not on an order), the spent split into points taken off
     * a bill (`points_spent_cash`, with the orders they came off, `cash_uses`) and points exchanged for a Reward's
     * Voucher (`points_spent_voucher`).
     *
     * @throws TenantNotSet
     */
    public function channels(): Builder
    {
        return WarehouseDatabase::forTenant(self::CHANNELS, $this->tenant->id());
    }

    /**
     * Members moving between tiers per day, by the tier they left (`from_tier` null on a first tier) and the reason.
     *
     * @throws TenantNotSet
     */
    public function tierMoves(): Builder
    {
        return WarehouseDatabase::forTenant(self::TIER_MOVES, $this->tenant->id());
    }

    /**
     * Each Member's spans on a tier (its code), `started_on` to `ended_on`, null while it lasts: the span covering a day
     * is their tier on it; with none they had no tier yet.
     *
     * @throws TenantNotSet
     */
    public function tierSpans(): Builder
    {
        return WarehouseDatabase::forTenant(self::TIER_SPANS, $this->tenant->id());
    }
}
