<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\Query\Builder;

/**
 * How the current Tenant's Members order (HITL 3 group A, A4), as dbt builds it from their Visits: their orders by
 * hour, each order with the gap since the one before, and the items on their orders. Members' orders only.
 */
final class OrderHabits
{
    public const HOURLY = 'cdp_member_orders_hourly';

    public const ORDER_GAPS = 'cdp_member_order_gaps';

    public const ITEMS = 'cdp_order_items';

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * Members' orders per business date, outlet and hour of completion in Malaysian time.
     *
     * @throws TenantNotSet
     */
    public function hourly(): Builder
    {
        return WarehouseDatabase::forTenant(self::HOURLY, $this->tenant->id());
    }

    /**
     * Each Member's order, with `gap_days` since their order before it: null on their first, 0 on the same day.
     *
     * @throws TenantNotSet
     */
    public function orderGaps(): Builder
    {
        return WarehouseDatabase::forTenant(self::ORDER_GAPS, $this->tenant->id());
    }

    /**
     * The items of each Member's order, one row per order, item and combo: `combo_id` null when sold alone.
     *
     * @throws TenantNotSet
     */
    public function items(): Builder
    {
        return WarehouseDatabase::forTenant(self::ITEMS, $this->tenant->id());
    }
}
