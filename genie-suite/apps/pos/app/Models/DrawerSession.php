<?php

namespace App\Models;

use App\Domain\Drawer\DrawerStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A counter's cash drawer session (B7). `document` is its state as App\Domain\Drawer\DrawerReducer answers it; the
 * other columns and its movements are a projection of it, written with it by App\Sync\DrawerStore. Amounts are sen.
 *
 * @property string $id made by the device (UUIDv7)
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $counter_id
 * @property string $device_id
 * @property Carbon $business_date
 * @property DrawerStatus $status
 * @property int $opening_float
 * @property int $floats_added
 * @property int $cash_sales
 * @property int $cash_refunds
 * @property int $pickups
 * @property int $expected
 * @property int|null $counted
 * @property int|null $variance counted − expected
 * @property string|null $variance_reason
 * @property bool $flagged
 * @property string $opened_by
 * @property Carbon $opened_at
 * @property string|null $counted_by
 * @property Carbon|null $counted_at
 * @property int|null $counted_change the number of the outlet's change that counted it
 * @property Carbon $changed_at
 * @property int $revision
 * @property array<string, mixed> $document
 * @property-read Counter $counter
 */
final class DrawerSession extends Model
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
            'status' => DrawerStatus::class,
            'opening_float' => 'integer',
            'floats_added' => 'integer',
            'cash_sales' => 'integer',
            'cash_refunds' => 'integer',
            'pickups' => 'integer',
            'expected' => 'integer',
            'counted' => 'integer',
            'variance' => 'integer',
            'flagged' => 'boolean',
            'opened_at' => 'datetime',
            'counted_at' => 'datetime',
            'counted_change' => 'integer',
            'changed_at' => 'datetime',
            'revision' => 'integer',
            'document' => 'array',
        ];
    }

    /** @return BelongsTo<Counter, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }

    /** @return HasMany<DrawerMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(DrawerMovement::class)->orderBy('position');
    }
}
