<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Outlets\OutletSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Outlet Details (IA v0.3, /outlet?id=): the outlet's summary, the same as
 * its slide-in (hi-fi v0.1).
 */
class OutletDetailController extends Controller
{
    use ProvidesDashboardPage;

    public function show(Request $request, OutletSummary $outletSummary): Response
    {
        $outletId = $request->string('id')->toString();

        if ($outletId === '') {
            abort(404);
        }

        $filters = DashboardFilters::fromRequest($request);
        $summary = $outletSummary->for($filters, $outletId);

        if ($summary === null) {
            abort(404);
        }

        return Inertia::render('Outlets/DetailView', $this->dashboardPageProps($request, Coverage::LastSync, $summary));
    }

    public function redirectLegacy(Request $request, string $outlet): RedirectResponse
    {
        $params = array_merge($request->query(), ['id' => $outlet]);

        return redirect()->route('outlet.show', $params);
    }
}
