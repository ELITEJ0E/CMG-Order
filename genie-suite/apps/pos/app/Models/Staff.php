<?php

namespace App\Models;

use App\Catalog\CatalogRevision;
use App\Catalog\ChangesCatalog;
use App\Domain\Staff\Pin;
use App\Domain\Staff\Role;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A POS staff member, who signs in on a paired device at their outlets with a PIN. The POS keeps them until the Back
 * Office provisions them (plan C2). Their outlets' catalogues list them, with their PIN's hash.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $code "HH-0142", unique per Tenant
 * @property string $name
 * @property string $short_name as the staff chip shows it, "Aisyah R."
 * @property Role $role
 * @property string $pin_hash App\Domain\Staff\PinHash
 * @property Carbon $pin_changed_at
 * @property int $pin_failures
 * @property Carbon|null $pin_locked_until
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Staff extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $table = 'staff';

    protected $fillable = ['code', 'name', 'short_name', 'role'];

    protected $hidden = ['pin_hash'];

    protected $attributes = ['active' => true, 'pin_failures' => 0];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'role' => Role::class,
            'pin_changed_at' => 'datetime',
            'pin_failures' => 'integer',
            'pin_locked_until' => 'datetime',
            'active' => 'boolean',
        ];
    }

    /** Not a wrong PIN's count or lock: the catalogue shows neither. */
    public function changedCatalog(): bool
    {
        return $this->wasChanged(['code', 'name', 'short_name', 'role', 'pin_hash', 'pin_changed_at', 'active']);
    }

    /** @return BelongsToMany<Outlet, $this> */
    public function outlets(): BelongsToMany
    {
        return $this->belongsToMany(Outlet::class, 'staff_outlets');
    }

    /**
     * Make these the outlets the staff member works at. The staff member is saved; the outlets are the Tenant's.
     *
     * @param  list<string>  $outletIds
     */
    public function assignOutlets(array $outletIds): void
    {
        $changes = $this->outlets()->sync(array_fill_keys($outletIds, ['tenant_id' => $this->tenant_id]));

        // A pivot sync goes around the model events: the outlets' catalogues list their staff.
        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            app(CatalogRevision::class)->touchTenant($this->tenant_id);
        }
    }

    /**
     * Give the staff member a new PIN, which also ends any lock on changing it. The caller saves.
     */
    public function setPin(Pin $pin): void
    {
        $this->forceFill([
            'pin_hash' => $pin->hash(),
            'pin_changed_at' => now(),
            'pin_failures' => 0,
            'pin_locked_until' => null,
        ]);
    }
}
