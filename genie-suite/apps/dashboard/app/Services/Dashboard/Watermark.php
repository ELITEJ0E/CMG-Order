<?php

namespace App\Services\Dashboard;

use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Support\Carbon;

/**
 * The Tenant's Watermark: its last Closed Day. Pages whose figures read batch
 * marts only (Coverage::Watermark) cover a period that runs past it only to it.
 */
class Watermark
{
    public function __construct(private readonly MartQuery $martQuery) {}

    /** Null before the first nightly build, or for no Tenant. */
    public function closedThrough(DashboardFilters $filters): ?Carbon
    {
        $date = $this->martQuery->builder(Mart::BatchWatermark, $filters)
            ->value('closed_through_date');

        return $date === null ? null : Carbon::parse($date)->startOfDay();
    }
}
