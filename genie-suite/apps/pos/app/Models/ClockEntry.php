<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A staff member's clock-in to clock-out at an outlet (B7). `document` is its state as App\Domain\Clock\ClockReducer
 * answers it; the other columns are a projection of it, written with it by App\Sync\ClockStore.
 *
 * @property string $id made by the device (UUIDv7)
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $counter_id
 * @property string $staff_id
 * @property Carbon $business_date
 * @property Carbon $clocked_in_at
 * @property Carbon|null $clocked_out_at
 * @property string|null $clocked_out_by
 * @property bool $flagged
 * @property Carbon $changed_at
 * @property int $revision
 * @property array<string, mixed> $document
 * @property-read Staff $staff
 */
final class ClockEntry extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'business_date' => 'date',
            'clocked_in_at' => 'datetime',
            'clocked_out_at' => 'datetime',
            'flagged' => 'boolean',
            'changed_at' => 'datetime',
            'revision' => 'integer',
            'document' => 'array',
        ];
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
