<?php

namespace App\Export\Http;

use App\Export\BuildWorkbook;
use App\Export\PageExportAccess;
use App\Export\WorkbookExport;
use App\Tenancy\CurrentTenant;
use Genie\Export\WorkbookExportStatus;
use Genie\Export\WorkbookPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The top bar's Export as Excel (CDP prototype v1.1 `wireExport`; the Dashboard's WorkbookExportController): the page
 * sends what each card shows, and the workbook is written on the `exports` queue (BuildWorkbook), a sheet per card,
 * then a last one saying what was exported. The page polls the export, then downloads it. An export is its person's
 * alone, in the Tenant it was made in. Anyone signed in to the CDP may export what their page shows, but for a page
 * that lists Members' personal details, which needs Export Members (HITL 110, PageExportAccess): the request names the
 * page's path, and the router resolves it to the page's route here.
 */
final class WorkbookExportController
{
    public function store(Request $request, CurrentTenant $tenant, PageExportAccess $access): JsonResponse
    {
        $path = $request->json('page');
        $page = is_string($path) && strlen($path) <= 2000 ? $access->pageAt($path) : null;

        if ($page === null) {
            throw ValidationException::withMessages(['page' => 'The page to export is not a page of the CDP.']);
        }

        abort_unless($access->allows($page), 403);

        $payload = WorkbookPayload::fromArray($request->json()->all());

        $export = WorkbookExport::query()->create([
            'user_id' => $request->user()->id,
            'status' => WorkbookExportStatus::Queued,
            'filename' => (Str::slug($payload->title) ?: 'page-export').'.xlsx',
        ]);

        BuildWorkbook::dispatch($tenant->id(), $export->id, $payload, app()->getLocale());

        return response()->json(['export' => $export->fresh()?->toClient()], 202);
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
