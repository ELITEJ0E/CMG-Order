<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardFilters;
use App\Services\Sync\TenantSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Sync button: queues the Tenant's Sync for the data pipeline's runner, then polls it until the marts are rebuilt.
 */
class SyncController extends Controller
{
    public function store(Request $request, TenantSync $sync): JsonResponse
    {
        $tenantId = DashboardFilters::resolveTenantId($request);
        abort_if($tenantId === null, 403);

        $start = $sync->start($tenantId, $request->user()?->id);

        return response()->json(['run' => $start->run->toClient()], $start->started ? 202 : 200);
    }

    public function show(Request $request, int $run, TenantSync $sync): JsonResponse
    {
        $tenantId = DashboardFilters::resolveTenantId($request);
        $found = $tenantId === null ? null : $sync->find($tenantId, $run);
        abort_if($found === null, 404);

        return response()->json([
            'run' => $found->toClient(),
            'refreshedAt' => $sync->refreshedAt($tenantId),
        ]);
    }
}
