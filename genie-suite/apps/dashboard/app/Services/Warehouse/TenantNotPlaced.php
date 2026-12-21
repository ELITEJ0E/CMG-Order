<?php

namespace App\Services\Warehouse;

use RuntimeException;

/** A Tenant with no file naming its warehouse: its data can't be read, and nothing guesses where it is. */
final class TenantNotPlaced extends RuntimeException
{
    public static function tenant(int $tenantId): self
    {
        return new self(
            "Tenant {$tenantId} has no placement: no file in data-pipeline/tenants/ names it, so its warehouse is "
            .'unknown. Each Tenant\'s file says its warehouse (`warehouse = "pool_1"`).'
        );
    }

    /** A query for no Tenant (none signed in, or ID 0): there is no warehouse to read, and no rows are anyone's. */
    public static function none(?int $tenantId): self
    {
        return new self(sprintf(
            'A warehouse query needs a Tenant, and got %s: it is never run across Tenants.',
            $tenantId === null ? 'none' : "Tenant ID {$tenantId}",
        ));
    }
}
