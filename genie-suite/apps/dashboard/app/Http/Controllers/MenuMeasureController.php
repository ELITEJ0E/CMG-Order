<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Menu\MenuKpis;
use App\Services\Menu\MenuMeasure;
use App\Services\Menu\MenuMeasureBreakdown;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A menu measure's page (hi-fi v0.1 `food-cost`, `average-selling-price`,
 * `units-sold`, and recipe cost per unit; /menu/{measure}): its trend through
 * the period, then the measure split by category or item.
 */
class MenuMeasureController extends Controller
{
    use ProvidesDashboardPage;

    public function show(
        Request $request,
        MenuMeasure $measure,
        MenuKpis $menuKpis,
        MenuMeasureBreakdown $breakdown,
    ): Response {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Menu/MeasureView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'measure' => $measure->metricId(),
            'metric' => $menuKpis->for($filters)[$measure->metricId()],
            'breakdowns' => collect($measure->dimensions())
                ->mapWithKeys(fn (BreakdownDimension $dimension) => [
                    $dimension->value => $breakdown->for($filters, $measure, $dimension),
                ])
                ->all(),
        ]));
    }
}
