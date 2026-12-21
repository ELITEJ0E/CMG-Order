<?php

namespace App\Http\Controllers;

use App\Jobs\BuildWorkbook;
use App\Models\WorkbookExport;
use App\Services\Dashboard\DashboardFilters;
use Genie\Export\WorkbookExportStatus;
use Genie\Export\WorkbookPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The top bar's Export as Excel (HITL 2 a, F9, step 13): the page sends what
 * each card shows, under its filters (the query string, which names the
 * Tenant); the workbook is written on the `exports` queue (BuildWorkbook), a
 * sheet per card. The page polls the export, then downloads it. An export is
 * its user's alone.
 */
class WorkbookExportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $payload = WorkbookPayload::fromArray($request->json()->all());
        $filters = DashboardFilters::fromRequest($request);

        $export = WorkbookExport::query()->create([
            'user_id' => $request->user()->id,
            'tenant_id' => $filters->tenantId(),
            'status' => WorkbookExportStatus::Queued,
            'filename' => (Str::slug($payload->title) ?: 'page-export').'.xlsx',
        ]);

        BuildWorkbook::dispatch($export->id, $payload, app()->getLocale());

        return response()->json(['export' => $export->fresh()->toClient()], 202);
    }

    public function show(Request $request, WorkbookExport $export): JsonResponse
    {
        abort_unless($export->user_id === $request->user()->id, 404);

        return response()->json(['export' => $export->toClient()]);
    }

    public function download(Request $request, WorkbookExport $export): StreamedResponse
    {
        abort_unless($export->user_id === $request->user()->id, 404);
        abort_unless($export->status === WorkbookExportStatus::Ready && $export->path !== null, 404);

        return Storage::disk('local')->download($export->path, $export->filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
