<?php

namespace App\Models;

use App\Services\Warehouse\WarehouseNotChosen;
use App\Services\Warehouse\Warehouses;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A table dbt builds in every warehouse (`core.*`, `marts.*`): the same table in each, each warehouse holding its own
 * Tenants' rows. It has no connection of its own, so a query names the Tenant whose warehouse it reads:
 *
 *     DailySalesByOutlet::forTenant($tenantId)   // the Tenant's rows, in the Tenant's warehouse
 *     DimEiosValueAlias::inWarehouseOf($tenantId) // a table with no Tenant column, in the Tenant's warehouse
 *
 * `query()` and anything else with no warehouse throws WarehouseNotChosen rather than reaching the Dashboard's own
 * database. A model read through a Tenant's query keeps that connection, as do its relations.
 */
abstract class WarehouseModel extends Model
{
    public $timestamps = false;

    /** @return Builder<static> The Tenant's rows, in the Tenant's warehouse. */
    public static function forTenant(int $tenantId): Builder
    {
        return static::inWarehouseOf($tenantId)->where('tenant_id', $tenantId);
    }

    /** @return Builder<static> The table in the Tenant's warehouse, every row of it: for a table with no Tenant column. */
    public static function inWarehouseOf(int $tenantId): Builder
    {
        return static::on(app(Warehouses::class)->connectionFor($tenantId));
    }

    /** @return Builder<static> The table in a warehouse, by name: for work on a warehouse rather than a Tenant. */
    public static function inWarehouse(string $warehouse): Builder
    {
        return static::on(app(Warehouses::class)->connectionNamed($warehouse));
    }

    public function getConnection(): Connection
    {
        if ($this->getConnectionName() === null) {
            throw WarehouseNotChosen::for(static::class);
        }

        return parent::getConnection();
    }
}
