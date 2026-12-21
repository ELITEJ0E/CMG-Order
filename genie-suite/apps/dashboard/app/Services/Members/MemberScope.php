<?php

namespace App\Services\Members;

use App\Services\Dashboard\DashboardFilters;

/**
 * The scope the Members page reads: tenant, outlets and dates. The page has
 * no channel or order type filter, so any carried over from another page's
 * query string is dropped rather than silently narrowing the member figures.
 */
final class MemberScope
{
    public static function of(DashboardFilters $filters): DashboardFilters
    {
        return $filters->withoutDimensions();
    }
}
