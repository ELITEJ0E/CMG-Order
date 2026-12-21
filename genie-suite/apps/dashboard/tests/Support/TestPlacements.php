<?php

namespace Tests\Support;

use App\Services\Warehouse\Placements;

/**
 * The tests' placements: each Tenant's warehouse as a test sets it (placeTenant), in place of the Tenants' files
 * (App\Services\Warehouse\TenantFilePlacements), so a test can place the Tenants it creates.
 */
final class TestPlacements implements Placements
{
    /** @var array<int, string> */
    private array $warehouses = [];

    public function warehouseOf(int $tenantId): ?string
    {
        return $this->warehouses[$tenantId] ?? null;
    }

    public function place(int $tenantId, ?string $warehouse, bool $replace = true): void
    {
        if (! $replace && isset($this->warehouses[$tenantId])) {
            return;
        }
        if ($warehouse === null) {
            unset($this->warehouses[$tenantId]);

            return;
        }
        $this->warehouses[$tenantId] = $warehouse;
    }
}
