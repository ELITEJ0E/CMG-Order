<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberKpis;
use App\Services\Members\MemberMeasure;
use App\Services\Members\MemberMeasureBreakdown;
use App\Services\Members\MemberScope;
use App\Services\Sales\SalesKpis;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A Members measure's page (hi-fi v0.1 `active-members`, `new-members`,
 * `member-retention-rate`, `members-at-risk`; /members/{measure}): its trend
 * through the period, with the measures it can be set beside, then the measure by outlet or by the channel members
 * joined through. Member Retention Rate's rows show the members behind the
 * rate; Members at Risk is the Recency Distribution alone, as drawn.
 */
class MemberMeasureController extends Controller
{
    use ProvidesDashboardPage;

    public function show(
        Request $request,
        MemberMeasure $measure,
        MemberKpis $memberKpis,
        MemberMeasureBreakdown $breakdown,
        SalesKpis $salesKpis,
    ): Response {
        $filters = MemberScope::of(DashboardFilters::fromRequest($request));
        $dimensions = collect($measure->dimensions());
        $metrics = $measure === MemberMeasure::MembersAtRisk ? [] : $memberKpis->for($filters)['metrics'];

        return Inertia::render('Members/MeasureView', $this->dashboardPageProps($request, Coverage::Watermark, [
            'measure' => $measure->metricId(),
            'metric' => $metrics[$measure->metricId()] ?? null,
            'compare' => collect($measure->compareWith())
                ->mapWithKeys(fn (string $id) => [$id => $id === 'orders' ? $salesKpis->dailyOrders($filters) : $metrics[$id]])
                ->all(),
            'breakdowns' => $measure === MemberMeasure::MemberRetentionRate ? [] : $dimensions
                ->mapWithKeys(fn (BreakdownDimension $dimension) => [
                    $dimension->value => $breakdown->for($filters, $measure, $dimension),
                ])
                ->all(),
            'retention' => $measure === MemberMeasure::MemberRetentionRate ? $dimensions
                ->mapWithKeys(fn (BreakdownDimension $dimension) => [
                    $dimension->value => $breakdown->retention($filters, $dimension),
                ])
                ->all() : [],
            'recency' => $measure === MemberMeasure::MembersAtRisk ? $breakdown->recency($filters) : [],
        ]));
    }
}
