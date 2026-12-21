<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Operations\OperationsHours;
use App\Services\Operations\OperationsKpis;
use App\Services\Operations\OperationsMeasure;
use App\Services\Operations\OperationsMeasureBreakdown;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An operations measure's page (hi-fi v0.1 `prep-time` and the rest;
 * /operations/{measure}): a time through the day, or a rate through the
 * period, then the measure by outlet, channel or order type, worst first.
 */
class OperationsMeasureController extends Controller
{
    use ProvidesDashboardPage;

    public function show(
        Request $request,
        OperationsMeasure $measure,
        OperationsKpis $kpis,
        OperationsHours $hours,
        OperationsMeasureBreakdown $breakdown,
    ): Response {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Operations/MeasureView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'measure' => $measure->metricId(),
            'metric' => $kpis->for($filters)[$measure->metricId()],
            'hours' => $measure->lifecycleColumn() === null ? null : $hours->for($filters, $measure),
            'breakdowns' => collect($measure->dimensions())
                ->mapWithKeys(fn (BreakdownDimension $dimension) => [
                    $dimension->value => $breakdown->for($filters, $measure, $dimension),
                ])
                ->all(),
        ]));
    }
}
