<?php

namespace App\Http\Controllers;

use App\Data\Outlets\OutletSalesRowData;
use App\Data\Outlets\SameStoreGrowthData;
use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Operations\OutletOperationsQuery;
use App\Services\Sales\SalesMetricsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Outlets (IA v0.3, /outlets): Same-Store Growth, then every outlet in scope
 * with its sales or its operations.
 */
class OutletsController extends Controller
{
    use ProvidesDashboardPage;

    public function index(
        Request $request,
        SalesMetricsQuery $salesMetricsQuery,
        OutletOperationsQuery $outletOperationsQuery,
    ): Response {
        $filters = DashboardFilters::fromRequest($request);
        $performance = $salesMetricsQuery->outletPerformance($filters);

        return Inertia::render('Outlets/OutletsView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'sameStoreGrowth' => SameStoreGrowthData::fromPerformance($performance),
            'sales' => array_map(OutletSalesRowData::fromPerformance(...), $performance['outlets']),
            'operations' => $outletOperationsQuery->byOutlet($filters),
        ]));
    }
}
