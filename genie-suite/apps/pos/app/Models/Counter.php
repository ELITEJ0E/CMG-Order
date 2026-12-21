<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A till at an outlet ("Counter 1"), which devices are paired to. Its number is unique in the outlet: B5 makes order
 * numbers per counter from it, and they restart each business day (B7).
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $name
 * @property int $number
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Outlet $outlet
 */
final class Counter extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** The highest counter number (a smallint, and more than any outlet has tills). */
    public const MAX_NUMBER = 999;

    protected $fillable = ['name', 'number'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'number' => 'integer', 'active' => 'boolean'];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * The highest order number the server has for the counter on the business day (numbers restart each day); 0
     * before its first order of the day, or with no day.
     */
    public function lastOrderNumber(?string $businessDate): int
    {
        return $businessDate === null ? 0 : (int) Order::query()->where(['counter_id' => $this->id, 'business_date' => $businessDate])->max('number');
    }

    /**
     * Take the counter out of use: its devices are revoked at once, as an outlet's are.
     */
    public function deactivate(): void
    {
        DB::transaction(function (): void {
            $this->forceFill(['active' => false])->save();
            $this->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);
        });
    }

    public function activate(): void
    {
        $this->forceFill(['active' => true])->save();
    }
}
