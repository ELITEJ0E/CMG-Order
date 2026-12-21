<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One choice in a modifier group ("Upgrade to Large Fries", +RM 3.50).
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $modifier_group_id
 * @property string $code unique in its group
 * @property string $name
 * @property int $price sen, on top of the item's
 * @property bool $is_default chosen when the popup opens, unless the item names its own defaults
 * @property bool $takes_quantity can be chosen more than once (2× Truffle Mayo)
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ModifierGroup $modifierGroup
 */
final class ModifierOption extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = ['code', 'name', 'price', 'is_default', 'takes_quantity', 'sort', 'active'];

    protected $attributes = ['is_default' => false, 'takes_quantity' => false, 'sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'price' => 'integer',
            'is_default' => 'boolean',
            'takes_quantity' => 'boolean',
            'sort' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ModifierGroup, $this> */
    public function modifierGroup(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class);
    }
}
