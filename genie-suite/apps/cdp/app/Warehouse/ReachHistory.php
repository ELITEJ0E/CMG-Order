<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\Query\Builder;

/**
 * The current Tenant's reachable Members over time (CDP v1.1 gaps W6, the Reachable Members page), replayed by dbt
 * from the consent history: a row per day and combination of broadcast channels the Members had marketing consent on
 * (`sms`, `whatsapp`, `push`, at least one), each Member in one, from the Tenant's first POS Order (D12), every
 * combination on every day, 0 included.
 */
final readonly class ReachHistory
{
    public const DAILY = 'cdp_reachable_daily';

    /** The broadcast channels, as the mart's columns name them. */
    public const CHANNELS = ['sms', 'whatsapp', 'push'];

    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @throws TenantNotSet
     */
    public function daily(): Builder
    {
        return WarehouseDatabase::forTenant(self::DAILY, $this->tenant->id());
    }
}
