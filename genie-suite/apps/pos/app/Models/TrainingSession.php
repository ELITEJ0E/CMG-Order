<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A device's training session (B15), from `TrainingStarted` to `TrainingEnded`. `document` is its state as
 * App\Domain\Training\TrainingReducer answers it; the other columns are a projection of it, written with it by
 * App\Sync\TrainingStore. Kept for good: the audit of who trained, when and on whose approval. Its practice orders stay on the
 * tablet (B15r).
 *
 * @property string $id made by the device (UUIDv7)
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $counter_id
 * @property string $device_id
 * @property string $started_by
 * @property string|null $approved_by
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $ended_by
 * @property bool $flagged
 * @property Carbon $changed_at
 * @property int $revision
 * @property array<string, mixed> $document
 * @property-read Device $device
 * @property-read Counter $counter
 */
final class TrainingSession extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'flagged' => 'boolean',
            'changed_at' => 'datetime',
            'revision' => 'integer',
            'document' => 'array',
        ];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return BelongsTo<Counter, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }
}
