<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Rewards\RewardKpis;
use App\Services\Rewards\RewardTiers;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Loyalty ▸ Rewards (/rewards, a CDP page, hi-fi v0.1 `#rewards`): are
 * members worth what their rewards cost? Member Sales Share, Member AOV
 * Uplift, Reward Cost and Points Outstanding, then Members by Tier.
 */
class RewardsController extends Controller
{
    use ProvidesDashboardPage;

    public function rewardsView(Request $request, RewardKpis $rewardKpis, RewardTiers $rewardTiers): Response
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Rewards/RewardsView', $this->dashboardPageProps($request, Coverage::Watermark, [
            ...$rewardKpis->for($filters),
            'tiers' => $rewardTiers->for($filters),
        ]));
    }
}
