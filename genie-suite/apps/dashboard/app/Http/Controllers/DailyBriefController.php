<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateDailyBriefRequest;
use App\Services\AiEngine\DailyBriefs;
use App\Services\Dashboard\DashboardFilters;
use App\Support\TenantPlan;
use Illuminate\Http\RedirectResponse;

/**
 * Today's Brief's demo Generate: has the AI Engine write the Tenant's brief
 * now, from the closing date picked in its dialog. Demo only
 * (ai_engine.daily_brief.demo); briefs are otherwise to be written after
 * each Sync.
 */
class DailyBriefController extends Controller
{
    public function store(GenerateDailyBriefRequest $request, DailyBriefs $briefs): RedirectResponse
    {
        abort_unless((bool) config('ai_engine.daily_brief.demo'), 404);

        $tenantId = DashboardFilters::resolveTenantId($request);
        abort_if($tenantId === null, 403);

        $briefs->request(
            $tenantId,
            $request->string('closing_date')->toString(),
            entitlements: TenantPlan::entitlements($request),
        );

        return back();
    }
}
