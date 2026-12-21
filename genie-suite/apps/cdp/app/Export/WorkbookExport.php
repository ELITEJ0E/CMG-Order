<?php

namespace App\Export;

use App\Models\InCdpDatabase;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Genie\Export\WorkbookExportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * One Export as Excel from the top bar (CDP prototype v1.1 `wireExport`; the Dashboard's WorkbookExport): the page's
 * cards, written into a workbook on the `exports` queue (BuildWorkbook), for the person who asked to download. Its file
 * is on the local disk at `path` once it is ready; both go after config('cdp.export.keep_hours').
 *
 * @property string $id
 * @property int $tenant_id
 * @property int $user_id
 * @property WorkbookExportStatus $status
 * @property string $filename
 * @property string|null $path
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 */
class WorkbookExport extends Model
{
    use BelongsToTenant;
    use HasUuids;
    use InCdpDatabase;
    use Prunable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => WorkbookExportStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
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
     * Every Tenant's, the schedule pruning with no Tenant current.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScope('tenant')
            ->where('created_at', '<', now()->subHours((int) config('cdp.export.keep_hours', 24)));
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
