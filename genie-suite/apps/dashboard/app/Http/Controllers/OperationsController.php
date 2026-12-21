<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Operations\OperationsKpis;
use App\Services\Operations\OutletOperationsQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operations (IA v0.3): Performance (/operations), the prep, serve and
 * delivery times, and Fulfillment (/operations/fulfillment), the fulfillment,
 * cancellation and refund rates. Each page is three KPI cards over every
 * outlet in scope, ranked on the selected measure.
 */
class OperationsController extends Controller
{
    use ProvidesDashboardPage;

    public function operationsView(Request $request, OperationsKpis $kpis, OutletOperationsQuery $outlets): Response
    {
        return $this->page($request, $kpis, $outlets, 'Operations/OperationsView', ['prepTime', 'serveTime', 'deliveryTime']);
    }

    public function fulfillmentView(Request $request, OperationsKpis $kpis, OutletOperationsQuery $outlets): Response
    {
        return $this->page($request, $kpis, $outlets, 'Operations/FulfillmentView', ['fulfillmentRate', 'cancellationRate', 'refundRate']);
    }

    /**
     * @param  list<string>  $measures
     */
    private function page(
        Request $request,
        OperationsKpis $kpis,
        OutletOperationsQuery $outlets,
        string $component,
        array $measures,
    ): Response {
        $filters = DashboardFilters::fromRequest($request);
        $rows = $outlets->byOutlet($filters);

        return Inertia::render($component, $this->dashboardPageProps($request, Coverage::LastSync, [
            'metrics' => Arr::only($kpis->for($filters, $rows), $measures),
            'outlets' => $rows,
        ]));
    }
}
