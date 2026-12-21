<?php

namespace App\Warehouse\Http;

use App\Warehouse\WarehouseSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sync Now, from the top bar's data status (CDP prototype v1.1 `wireSync`): queues the CDP's build, or answers with the
 * one already queued or running, then answers the pill's polls until the build ends and the page reloads.
 */
final class SyncController
{
    public function store(Request $request, WarehouseSync $sync): JsonResponse
    {
        $start = $sync->start($request->user()?->id);

        return response()->json(['run' => $start['run']], $start['started'] ? 202 : 200);
    }

    public function show(int $run, WarehouseSync $sync): JsonResponse
    {
        $found = $sync->find($run);
        abort_if($found === null, 404);

        return response()->json(['run' => $found, 'refreshedAt' => $sync->refreshedAt()]);
    }
}
