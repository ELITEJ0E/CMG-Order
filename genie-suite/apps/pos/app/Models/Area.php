<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An area of an outlet's floor ("Main Hall", "Outdoor"), each its own board on the floor plan. A deactivated area takes
 * its tables off the devices.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $name unique in the outlet
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Outlet $outlet
 */
final class Area extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = ['name', 'sort', 'active'];

    protected $attributes = ['sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'sort' => 'integer', 'active' => 'boolean'];
    }

    public function catalogOutletId(): ?string
    {
        return $this->outlet_id;
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return HasMany<Table, $this> */
    public function tables(): HasMany
    {
        return $this->hasMany(Table::class);
    }
}
