<?php

namespace App\Http\Controllers;

use App\Support\CdpAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Loyalty (/loyalty). With the CDP it is Loyalty ▸ Rewards, as since hi-fi
 * v0.1. Without it, the unlock page (hi-fi v1.2 `#unlock`, HITL 36): what
 * Loyalty does and Get Loyalty, which goes to the plan page once there is
 * one (`dashboard.loyalty_plan_url`).
 */
class LoyaltyController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (CdpAccess::granted($request)) {
            return redirect()->route('rewards', $request->query());
        }

        return Inertia::render('Loyalty/UnlockView', [
            'planUrl' => config('dashboard.loyalty_plan_url'),
        ]);
    }
}
