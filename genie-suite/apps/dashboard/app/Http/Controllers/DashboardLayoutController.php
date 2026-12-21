<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveDashboardLayoutRequest;
use App\Models\DashboardLayout;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * Customise's Done on My Dashboard: saves the user's board, or, for the
 * standard board (Reset to Default, then Done), deletes it (HITL 49 a).
 */
class DashboardLayoutController extends Controller
{
    public function update(SaveDashboardLayoutRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        DashboardLayout::store($user, $request->cards());

        return back();
    }
}
