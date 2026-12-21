<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberFunnel;
use App\Services\Members\MemberKpis;
use App\Services\Members\MemberScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members (/members, hi-fi v0.1 `#members`): are members coming back? The
 * four member figures, each opening its measure page, and the Acquisition
 * Funnel from an order to a reward. Scoped by outlet and period only
 * (MemberScope).
 */
class CustomersController extends Controller
{
    use ProvidesDashboardPage;

    public function membersView(Request $request, MemberKpis $memberKpis, MemberFunnel $memberFunnel): Response
    {
        $filters = MemberScope::of(DashboardFilters::fromRequest($request));
        $kpis = $memberKpis->for($filters);

        return Inertia::render('Members/MembersView', $this->dashboardPageProps($request, Coverage::Watermark, [
            'metrics' => $kpis['metrics'],
            'notes' => $kpis['notes'],
            'funnel' => $memberFunnel->for($filters),
        ]));
    }
}
