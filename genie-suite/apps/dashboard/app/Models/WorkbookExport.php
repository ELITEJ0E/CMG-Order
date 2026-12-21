<?php

namespace App\Models;

use Genie\Export\WorkbookExportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One Export as Excel (step 13): the page's cards, written into a workbook
 * on the `exports` queue (App\Jobs\BuildWorkbook), for the user who asked to
 * download. Its file is on the local disk at `path` once it is ready; both
 * go after config('dashboard.export.keep_hours').
 */
class WorkbookExport extends Model
{
    use HasUuids;
    use Prunable;

    protected $fillable = [
        'user_id',
        'tenant_id',
        'status',
        'filename',
        'path',
        'error',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'tenant_id' => 'integer',
        'status' => WorkbookExportStatus::class,
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Where its file is written, on the local disk. */
    public function filePath(): string
    {
        return "exports/{$this->id}.xlsx";
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subHours((int) config('dashboard.export.keep_hours', 24)));
    }

    protected function pruning(): void
    {
        Storage::disk('local')->delete($this->filePath());
    }

    /**
     * @return array{id: string, status: string, error: string|null}
     */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'error' => $this->status === WorkbookExportStatus::Failed ? $this->error : null,
        ];
    }
}
