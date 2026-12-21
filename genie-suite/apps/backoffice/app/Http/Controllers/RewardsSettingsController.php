<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use Genie\Shared\Rewards\PointsEarnRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings → Rewards for the CURRENT business: how many points customers earn,
 * and whether they still earn points on orders paid (partly) with points.
 */
class RewardsSettingsController extends Controller
{
    private function current(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    public function edit(Request $request): View
    {
        $business = $this->current($request);

        return view('settings.rewards', [
            'business' => $business,
            'rate' => old('points_earn_rate', (float) ($business->points_earn_rate ?? 1)),
            'rule' => old('points_earn_when_redeeming', (PointsEarnRule::tryFrom((string) $business->points_earn_when_redeeming) ?? PointsEarnRule::DEFAULT)->value),
            'currency' => $business->currency ?: 'MYR',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = $this->current($request);

        $validated = $request->validate([
            'points_earn_rate' => ['required', 'numeric', 'min:0', 'max:1000'],
            'points_earn_when_redeeming' => ['required', Rule::in(PointsEarnRule::values())],
        ], [], [
            'points_earn_rate' => 'points per '.($business->currency ?: 'MYR').'1',
            'points_earn_when_redeeming' => 'earning when points are used',
        ]);

        $business->update([
            'points_earn_rate' => round((float) $validated['points_earn_rate'], 2),
            'points_earn_when_redeeming' => $validated['points_earn_when_redeeming'],
        ]);

        return redirect()->route('portal.settings.rewards')->with('status', 'Rewards settings saved.');
    }
}
