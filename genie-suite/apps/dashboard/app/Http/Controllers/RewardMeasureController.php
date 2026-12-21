<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberScope;
use App\Services\Rewards\RewardKpis;
use App\Services\Rewards\RewardMeasure;
use App\Services\Rewards\RewardMeasureBreakdown;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A Rewards measure's page (hi-fi v0.1 `member-sales-share`,
 * `member-vs-non-member-order-value`, `reward-cost`, `points-outstanding`;
 * /rewards/{measure}): its trend, through the period or, for Member AOV
 * Uplift and Points Outstanding, the 12 months to the period's, with the
 * measures it can be set beside; then the
 * measure by outlet or by tier (by tier alone for Points Outstanding).
 */
class RewardMeasureController extends Controller
{
    use ProvidesDashboardPage;

    public function show(
        Request $request,
        RewardMeasure $measure,
        RewardKpis $rewardKpis,
        RewardMeasureBreakdown $breakdown,
    ): Response {
        $filters = MemberScope::of(DashboardFilters::fromRequest($request));
        $rows = fn (BreakdownDimension $dimension) => match ($measure) {
            RewardMeasure::MemberSalesShare => $breakdown->salesShare($filters, $dimension),
            RewardMeasure::MemberAovUplift => $breakdown->uplift($filters, $dimension),
            RewardMeasure::RewardCost => $breakdown->rewardCost($filters, $dimension),
            RewardMeasure::PointsOutstanding => $breakdown->liability($filters),
        };

        $metrics = $rewardKpis->for($filters)['metrics'];

        return Inertia::render('Rewards/MeasureView', $this->dashboardPageProps($request, Coverage::Watermark, [
            'measure' => $measure->metricId(),
            'metric' => $metrics[$measure->metricId()],
            'compare' => collect($measure->compareWith())
                ->mapWithKeys(fn (string $id) => [$id => $metrics[$id]])
                ->all(),
            'months' => match ($measure) {
                RewardMeasure::MemberAovUplift => $rewardKpis->monthlyUplift($filters),
                RewardMeasure::PointsOutstanding => $breakdown->monthlyLiability($filters),
                default => [],
            },
            'breakdowns' => collect($measure->dimensions())
                ->mapWithKeys(fn (BreakdownDimension $dimension) => [$dimension->value => $rows($dimension)])
                ->all(),
        ]));
    }
}
