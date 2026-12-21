<?php

namespace App\Models;

use App\Domain\BusinessDay\BusinessDayStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An outlet's business day (B7). `document` is its state as App\Domain\BusinessDay\BusinessDayReducer answers it; the
 * other columns are a projection of it, written with it by App\Sync\BusinessDayStore.
 *
 * @property string $id UUIDv5 of the outlet and the date
 * @property int $tenant_id
 * @property string $outlet_id
 * @property Carbon $business_date
 * @property BusinessDayStatus $status open or closed
 * @property string $opened_by
 * @property Carbon $opened_at
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property bool $flagged
 * @property Carbon $changed_at
 * @property int $revision
 * @property array<string, mixed> $document
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Outlet $outlet
 */
final class BusinessDay extends Model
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
            'status' => BusinessDayStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'flagged' => 'boolean',
            'changed_at' => 'datetime',
            'revision' => 'integer',
            'document' => 'array',
        ];
    }

    /** `YYYY-MM-DD` */
    public function date(): string
    {
        return $this->business_date->toDateString();
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return HasMany<ZReport, $this> */
    public function zReports(): HasMany
    {
        return $this->hasMany(ZReport::class)->orderBy('sequence');
    }
}
