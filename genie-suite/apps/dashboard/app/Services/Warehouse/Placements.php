<?php

namespace App\Services\Warehouse;

/**
 * Where each Tenant's data lives: its warehouse, by name (`pool_1`), as its file in data-pipeline/tenants/ says
 * (TenantFilePlacements). The data pipeline loads and builds each Tenant there by the same file.
 */
interface Placements
{
    /** The Tenant's warehouse name, or null when the Tenant has no placement. */
    public function warehouseOf(int $tenantId): ?string;
}
