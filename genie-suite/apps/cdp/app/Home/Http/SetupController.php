<?php

namespace App\Home\Http;

use App\Home\SetupGuide;
use App\Home\SetupStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Setup Guide's page (CDP hi-fi `setup.html`), under Home, and the marks staff set on its steps from the page or
 * the top bar's Setup icon. For staff who may configure loyalty, who may take every step (HITL 3 group A, A5). The
 * steps themselves are shared with every page (HandleInertiaRequests), for the Setup icon.
 */
final class SetupController
{
    public function show(): Response
    {
        return Inertia::render('Setup');
    }

    public function toggle(Request $request, SetupStep $step, SetupGuide $guide): RedirectResponse
    {
        $row = collect($guide->steps())->firstWhere('key', $step->value);
        abort_if($row === null || $row['locked'], 422);

        $guide->toggle($step, $request->user()->getAuthIdentifier());

        return back();
    }

    public function skip(Request $request, SetupGuide $guide): RedirectResponse
    {
        $guide->skipAll($request->user()->getAuthIdentifier());

        return back();
    }
}
