<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Genie\Auth\Tenants\TenantFetched;

/**
 * Keeps the Tenant's row current with its Keycloak Organization each time genie-auth's TenantDirectory reads it, so a
 * Tenant whose staff never signed in to the CDP still has one once Genie POS or a consumer app calls for it.
 */
final class RecordDirectoryTenant
{
    public function handle(TenantFetched $event): void
    {
        Tenant::query()->upsert(
            [['id' => $event->tenant->id, 'name' => $event->tenant->name, 'created_at' => now(), 'updated_at' => now()]],
            ['id'],
            ['name', 'updated_at'],
        );
    }
}
