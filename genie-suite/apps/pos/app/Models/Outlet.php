<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Catalog\DefaultTenderOptions;
use App\Domain\BusinessDay\BusinessDayStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One of a Tenant's outlets. Its ID is the `outlet_id` the CDP and the data pipeline see.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $code unique per Tenant
 * @property string $name
 * @property string $timezone an IANA zone, `Asia/Kuala_Lumpur` by default: the outlet's business day runs in it
 * @property bool $active
 * @property int $catalog_revision raised by every change to its catalogue (App\Catalog\CatalogRevision)
 * @property string|null $supplier_id the supplier it sells as (B14a): null for none, then it offers no tax invoices
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Outlet extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    public const DEFAULT_TIMEZONE = 'Asia/Kuala_Lumpur';

    protected $fillable = ['code', 'name', 'timezone', 'supplier_id'];

    protected $attributes = ['timezone' => self::DEFAULT_TIMEZONE, 'active' => true];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'active' => 'boolean', 'catalog_revision' => 'integer'];
    }

    /** A Tenant's first outlet brings it to the POS: it gets the default tender options then (B4b). */
    protected static function booted(): void
    {
        self::created(fn (self $outlet) => DefaultTenderOptions::seed((int) $outlet->tenant_id));
    }

    /** Its name and time zone are in its own catalogue. */
    public function catalogOutletId(): ?string
    {
        return $this->id;
    }

    public function changedCatalog(): bool
    {
        return $this->wasChanged(['code', 'name', 'timezone', 'active']);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Whether it issues full tax invoices (B14a): it has a supplier with e-invoicing on. */
    public function offersTaxInvoices(): bool
    {
        return $this->supplier_id !== null && Supplier::query()->whereKey($this->supplier_id)->where('einvoicing', true)->exists();
    }

    /** @return HasMany<Counter, $this> */
    public function counters(): HasMany
    {
        return $this->hasMany(Counter::class);
    }

    /** @return HasMany<BusinessDay, $this> */
    public function businessDays(): HasMany
    {
        return $this->hasMany(BusinessDay::class);
    }

    /**
     * The business day the outlet trades under: its latest open one, else its latest (closed) one; null before its
     * first.
     */
    public function currentBusinessDay(): ?BusinessDay
    {
        return $this->businessDays()->where('status', BusinessDayStatus::Open)->orderByDesc('business_date')->first()
            ?? $this->businessDays()->orderByDesc('business_date')->first();
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** @return HasOne<OutletSettings, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(OutletSettings::class);
    }

    /** @return HasMany<Area, $this> */
    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }

    /** @return HasMany<Table, $this> */
    public function tables(): HasMany
    {
        return $this->hasMany(Table::class);
    }

    /** @return BelongsToMany<Staff, $this> */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'staff_outlets');
    }

    /**
     * Take the outlet out of use: its devices are revoked at once and must be paired again if it comes back. Its
     * counters and staff are kept, so it can be activated again.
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
