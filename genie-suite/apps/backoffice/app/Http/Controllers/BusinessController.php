<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lists the owner's businesses and switches the active one. Reads the shared
 * `mini_app` database directly, scoped to the logged-in owner.
 */
class BusinessController extends Controller
{
    public function index(Request $request): View
    {
        $businesses = $request->user()
            ->businesses()
            ->latest()
            ->get();

        return view('businesses.index', ['businesses' => $businesses]);
    }

    /**
     * Set the active business for the session (header switcher). Only allows
     * switching to a business the owner actually owns.
     */
    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_id' => ['required', 'integer'],
            'redirect_to' => ['sometimes', 'in:settings,businesses'],
        ]);

        $owns = $request->user()
            ->businesses()
            ->whereKey($validated['business_id'])
            ->exists();

        if (! $owns) {
            abort(403);
        }

        $request->session()->put('current_business_id', $validated['business_id']);

        return match ($validated['redirect_to'] ?? null) {
            'settings' => redirect()->route('portal.settings'),
            'businesses' => redirect()->route('portal.businesses.index'),
            default => redirect()->back()->with('status', 'Switched business.'),
        };
    }
}
