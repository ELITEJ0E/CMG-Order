<?php

namespace App\Services\Warehouse;

/**
 * The one way to a Tenant's warehouse: its placement (its file, TenantFilePlacements) names the warehouse, and the
 * warehouse's name is a connection, `warehouse_<name>` (config/database.php, from WAREHOUSES and WAREHOUSE_<NAME>_*).
 * Every query of a Tenant's marts, dimensions and Syncs goes through here (App\Models\WarehouseModel::forTenant), so
 * it reaches that Tenant's warehouse and no other.
 *
 * Fails loudly, never falling back: a Tenant with no placement (TenantNotPlaced), or placed in a warehouse this
 * Dashboard has no connection for (UnknownWarehouse). Bound per request (scoped).
 */
final class Warehouses
{
    /** @var array<int, string> The connection name by Tenant ID. */
    private array $connections = [];

    public function __construct(private readonly Placements $placements) {}

    /** The connection of the Tenant's warehouse. */
    public function connectionFor(int $tenantId): string
    {
        return $this->connections[$tenantId] ??= $this->connectionNamed($this->warehouseOf($tenantId));
    }

    /** The Tenant's warehouse, by name. */
    public function warehouseOf(int $tenantId): string
    {
        return $this->placements->warehouseOf($tenantId) ?? throw TenantNotPlaced::tenant($tenantId);
    }

    /** The connection of a warehouse, by its name. */
    public function connectionNamed(string $warehouse): string
    {
        $connection = self::connectionName($warehouse);

        if (! in_array($warehouse, $this->names(), true) || config("database.connections.{$connection}") === null) {
            throw UnknownWarehouse::named($warehouse, $this->names());
        }

        return $connection;
    }

    /** @return list<string> The warehouses this Dashboard can reach (WAREHOUSES). */
    public function names(): array
    {
        return array_values((array) config('database.warehouses', []));
    }

    public static function connectionName(string $warehouse): string
    {
        return "warehouse_{$warehouse}";
    }
}
