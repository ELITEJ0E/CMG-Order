<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Data\Shared\TrendInterval;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Outlets\OutletGrowth;
use App\Services\Outlets\OutletRanking;
use App\Services\Sales\SalesMetricsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Outlets ▸ Growth (hi-fi v0.1): the overview (/outlets/growth) with its
 * three measures and the Outlet Ranking, and a page for each measure.
 */
class OutletGrowthController extends Controller
{
    use ProvidesDashboardPage;

    public function growth(Request $request, SalesMetricsQuery $salesMetricsQuery, OutletGrowth $growth): Response
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Outlets/GrowthView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'metrics' => [
                'sameStoreGrowth' => $growth->sameStoreMetric($filters),
                'salesPerOutlet' => $growth->salesPerOutlet($filters)['metric'],
            ],
            'newOutlets' => $growth->newOutletsSummary($filters),
            'outletRanking' => OutletRanking::of($salesMetricsQuery->outletPerformance($filters)['outlets']),
        ]));
    }

    /**
     * Same-Store Growth's page (hi-fi v1.2): the Trend by the interval the
     * period suits, or the one picked in its dropdown (`interval`, held in
     * the address until the period changes), then the growth by region.
     */
    public function sameStoreGrowth(Request $request, SalesMetricsQuery $salesMetricsQuery, OutletGrowth $growth): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $range = $filters->dateRange();
        $picked = TrendInterval::tryFrom((string) $request->query('interval'));
        $performance = $salesMetricsQuery->outletPerformance($filters, $picked);

        return Inertia::render('Outlets/SameStoreGrowthView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'metric' => $growth->sameStoreMetric($filters, $picked),
            'sameStoreNet' => $performance['sameStoreNet'],
            'intervals' => $range === null ? [] : TrendInterval::offeredFor($range['start'], $range['end']),
            'outletsCounted' => $performance['sameStoreComparableOutletCount'],
            'outletsSelling' => count($performance['outlets']),
            'byRegion' => $growth->sameStoreByRegion($filters, $performance['outlets']),
        ]));
    }

    public function salesPerOutlet(Request $request, OutletGrowth $growth): Response
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Outlets/SalesPerOutletView', $this->dashboardPageProps($request, Coverage::LastSync, [
            ...$growth->salesPerOutlet($filters),
        ]));
    }

    public function newOutlets(Request $request, OutletGrowth $growth): Response
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Outlets/NewOutletsView', $this->dashboardPageProps($request, Coverage::LastSync, [
            ...$growth->newOutlets($filters),
        ]));
    }
}
