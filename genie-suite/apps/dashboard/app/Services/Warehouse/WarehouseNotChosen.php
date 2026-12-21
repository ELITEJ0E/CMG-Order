<?php

namespace App\Services\Warehouse;

use LogicException;

/** A warehouse model queried without a warehouse: through query() rather than forTenant() or inWarehouse(). */
final class WarehouseNotChosen extends LogicException
{
    public static function for(string $model): self
    {
        return new self(
            "{$model} lives in each warehouse, so a query of it names the Tenant whose warehouse to read: "
            ."{$model}::forTenant(\$tenantId), not {$model}::query()."
        );
    }
}
