<?php

namespace App\Export;

use App\Tenancy\CurrentTenant;
use Genie\Export\WorkbookExportStatus;
use Genie\Export\WorkbookPayload;
use Genie\Export\WorkbookWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Writes an Export as Excel (WorkbookExport) as its Tenant: the cards the page sent, as it showed them, in the
 * language it was shown in. On its own `exports` queue, off the CDP's other jobs (the Dashboard's BuildWorkbook).
 */
final class BuildWorkbook implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $exportId,
        public readonly WorkbookPayload $payload,
        public readonly string $locale,
    ) {
        $this->onConnection('exports');
        // Stays under the connection's retry_after.
        $this->timeout = (int) config('cdp.export.timeout', 300);
    }

    public function handle(WorkbookWriter $writer): void
    {
        CurrentTenant::run($this->tenantId, function () use ($writer): void {
            $export = WorkbookExport::query()->find($this->exportId);

            if ($export === null || $export->status !== WorkbookExportStatus::Queued) {
                return;
            }

            $export->update(['status' => WorkbookExportStatus::Writing, 'started_at' => now()]);
            $disk = Storage::disk('local');
            $disk->makeDirectory('exports');
            // In the page's language, put back after: the worker writes other exports next.
            $this->withLocale($this->locale, fn () => $writer->write($disk->path($export->filePath()), $this->payload, __('About')));

            $export->update(['status' => WorkbookExportStatus::Ready, 'path' => $export->filePath(), 'finished_at' => now()]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, function (): void {
            $export = WorkbookExport::query()->find($this->exportId);

            if ($export === null) {
                return;
            }

            Storage::disk('local')->delete($export->filePath());
            $export->update([
                'status' => WorkbookExportStatus::Failed,
                'error' => __('The workbook could not be written. Try again, or narrow the period.'),
                'finished_at' => now(),
            ]);
        });

        report($exception);
    }
}
