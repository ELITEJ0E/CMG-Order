<?php

namespace App\Http\Controllers\Concerns;

use App\Data\Shared\Coverage;
use App\Services\Dashboard\BusinessDay;
use App\Services\Dashboard\DashboardFilterOptions;
use App\Services\Dashboard\DashboardFilters;
use Illuminate\Http\Request;

trait ProvidesDashboardPage
{
    /**
     * @return array<string, mixed>
     */
    protected function dashboardPageProps(Request $request, Coverage $coverage, array $extra = []): array
    {
        $filters = DashboardFilters::fromRequest($request);

        return array_merge([
            'filters' => $filters->toArray(),
            // Read only when the page is drawn: a partial reload (a deferred
            // card group, the Brief) keeps the options it has, so it doesn't
            // pay their reads again.
            'filterOptions' => fn (): array => DashboardFilterOptions::toArray($filters),
            'tenantId' => $filters->tenantId(),
            // Today's business date, for a page whose figures include it: today
            // is still trading, so its charts draw it apart. Null otherwise.
            'today' => $coverage === Coverage::LastSync
                ? BusinessDay::today()->toDateString()
                : null,
        ], $extra);
    }
}
