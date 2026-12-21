<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMeasureBreakdown;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A trading measure's page (hi-fi v0.1 `net-sales`, `gross-profit`, `orders`,
 * `aov`; /sales/{measure}): its trend through the period, with the measures
 * it can be set beside, then the measure split by outlet, channel, order
 * type or category.
 */
class SalesMeasureController extends Controller
{
    use ProvidesDashboardPage;

    public function show(
        Request $request,
        SalesMeasure $measure,
        SalesKpis $salesKpis,
        SalesMeasureBreakdown $breakdown,
    ): Response {
        $filters = DashboardFilters::fromRequest($request);
        $metrics = $salesKpis->for($filters);

        return Inertia::render('Sales/MeasureView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'measure' => $measure->metricId(),
            'metric' => $metrics[$measure->metricId()],
            'compare' => collect($measure->compareWith())
                ->mapWithKeys(fn (string $id) => [$id => $metrics[$id]])
                ->all(),
            'breakdowns' => collect($measure->dimensions())
                ->mapWithKeys(fn (BreakdownDimension $dimension) => [
                    $dimension->value => $breakdown->for($filters, $measure, $dimension),
                ])
                ->all(),
        ]));
    }
}
