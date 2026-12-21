<?php

namespace App\Jobs;

use App\Models\WorkbookExport;
use Genie\Export\WorkbookExportStatus;
use Genie\Export\WorkbookPayload;
use Genie\Export\WorkbookWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Writes an Export as Excel (WorkbookExport): the cards the page sent, as
 * it showed them, in the language it was shown in.
 */
class BuildWorkbook implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        public string $exportId,
        public WorkbookPayload $payload,
        public string $locale,
    ) {
        $this->onConnection('exports');
        // Stays under the connection's retry_after.
        $this->timeout = (int) config('dashboard.export.timeout', 900);
    }

    public function handle(WorkbookWriter $writer): void
    {
        $export = WorkbookExport::query()->find($this->exportId);

        if ($export === null || $export->status !== WorkbookExportStatus::Queued) {
            return;
        }

        $export->update(['status' => WorkbookExportStatus::Writing, 'started_at' => now()]);
        // In the page's language, put back after: the worker writes other exports next.
        $this->withLocale($this->locale, fn () => $this->write($export, $writer));

        $export->update([
            'status' => WorkbookExportStatus::Ready,
            'path' => $export->filePath(),
            'finished_at' => now(),
        ]);
    }

    private function write(WorkbookExport $export, WorkbookWriter $writer): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');

        $writer->write($disk->path($export->filePath()), $this->payload, __('About'));
    }

    public function failed(?Throwable $exception): void
    {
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
        report($exception);
    }
}
