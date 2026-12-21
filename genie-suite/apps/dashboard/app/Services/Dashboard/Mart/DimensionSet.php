<?php

namespace App\Services\Dashboard\Mart;

/**
 * Caller-side narrowing of which dimensions to filter on, separate from which
 * dimensions the mart actually has (MartDescriptor). TenantOnly is for reads
 * that are tenant-level by definition (performance-target actuals, member
 * visit frequency / top members) and must ignore outlet, channel, and order
 * type filters.
 */
enum DimensionSet
{
    case All;
    case TenantOnly;
}
