<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A menu category ("Burgers"), one of the Tenant's. A deactivated category takes its items off every device.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $code unique per Tenant
 * @property string $name
 * @property string|null $group the heading it sits under on the menu rail, "Core menu"
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Category extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = ['code', 'name', 'group', 'sort', 'active'];

    protected $attributes = ['sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'sort' => 'integer', 'active' => 'boolean'];
    }

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
