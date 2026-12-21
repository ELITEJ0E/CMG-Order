<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The current Tenant's Lifecycle Stages over time (slice 12, D6), replayed by dbt from the days its Members visited:
 * Members per stage per day, Stage Moves, join cohorts, and orders per day. Each starts at the Tenant's first POS Order (D12).
 */
final class LifecycleHistory
{
    public const DAILY = 'cdp_lifecycle_daily';

    public const MOVES = 'cdp_stage_moves';

    public const COHORTS = 'cdp_join_cohorts';

    public const TENANT_HISTORY = 'cdp_tenant_history';

    public const ORDERS = 'cdp_orders_daily';

    public const STAGES = 'cdp_member_stages';

    public const SPANS = 'cdp_member_stage_spans';

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * The business date of the Tenant's first POS Order, where the analytics start; null before its first.
     *
     * @throws TenantNotSet
     */
    public function firstOrderOn(): ?CarbonImmutable
    {
        $date = WarehouseDatabase::forTenant(self::TENANT_HISTORY, $this->tenant->id())->value('first_order_on');

        return $date === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $date);
    }

    /**
     * Members in each stage at the end of each day: every stage on every day, 0 included.
     *
     * @throws TenantNotSet
     */
    public function daily(): Builder
    {
        return WarehouseDatabase::forTenant(self::DAILY, $this->tenant->id());
    }

    /**
     * Members entering a stage per day, by the stage they left: `from_stage` is null on joining.
     *
     * @throws TenantNotSet
     */
    public function moves(): Builder
    {
        return WarehouseDatabase::forTenant(self::MOVES, $this->tenant->id());
    }

    /**
     * POS Orders not voided per day, with a Member or not, and of them the Members' orders.
     *
     * @throws TenantNotSet
     */
    public function orders(): Builder
    {
        return WarehouseDatabase::forTenant(self::ORDERS, $this->tenant->id());
    }

    /**
     * Members who joined each month, and how many of them visited in each of the 12 months after.
     *
     * @throws TenantNotSet
     */
    public function cohorts(): Builder
    {
        return WarehouseDatabase::forTenant(self::COHORTS, $this->tenant->id());
    }

    /**
     * Each Member's periods in a Lifecycle Stage: `started_on` to `ended_on`, null while it lasts.
     *
     * @throws TenantNotSet
     */
    public function stages(): Builder
    {
        return WarehouseDatabase::forTenant(self::STAGES, $this->tenant->id());
    }

    /**
     * Each Member's spans in a Lifecycle Stage before stages() merges them: one per span between two Visits, with
     * `visited_on`, the day visited it follows (null while never visited), so a day's days quiet is the day less it.
     *
     * @throws TenantNotSet
     */
    public function spans(): Builder
    {
        return WarehouseDatabase::forTenant(self::SPANS, $this->tenant->id());
    }
}
