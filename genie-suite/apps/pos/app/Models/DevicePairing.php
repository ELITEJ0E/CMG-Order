<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A one-time code that pairs a device to a counter (App\Devices\Pairing). Only the code's hash is kept, and the code
 * itself is pruned a week after it expires: by then it can neither pair nor replay a pairing, and the device keeps when
 * it was paired.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $counter_id
 * @property string $code_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property string|null $device_id the device the code paired
 * @property string|null $request_hash the pairing request's Idempotency-Key and body, hashed
 * @property Carbon $created_at
 * @property-read Outlet $outlet
 * @property-read Counter $counter
 * @property-read Device|null $device
 */
final class DevicePairing extends Model
{
    use BelongsToTenant;
    use HasUuids;
    use MassPrunable;

    public const KEEP_DAYS_AFTER_EXPIRY = 7;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Counter, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')->where('expires_at', '<', now()->subDays(self::KEEP_DAYS_AFTER_EXPIRY));
    }
}
