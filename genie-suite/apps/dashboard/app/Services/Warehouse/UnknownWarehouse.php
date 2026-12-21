<?php

namespace App\Services\Warehouse;

use RuntimeException;

/** A warehouse name this Dashboard has no connection for: missing from WAREHOUSES, or without its settings. */
final class UnknownWarehouse extends RuntimeException
{
    /** @param  list<string>  $known */
    public static function named(string $warehouse, array $known): self
    {
        $prefix = 'WAREHOUSE_'.strtoupper($warehouse).'_';

        return new self(sprintf(
            "Warehouse '%s' is not one this Dashboard can reach (WAREHOUSES=%s): add it to WAREHOUSES, with %s*.",
            $warehouse,
            implode(',', $known),
            $prefix,
        ));
    }
}
