<?php

namespace App\Models;

use App\Catalog\ChangesCatalog;
use App\Domain\Menu\ModifierGroup as DomainModifierGroup;
use App\Domain\Menu\ModifierOption as DomainModifierOption;
use App\Domain\Money\Money;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A modifier group ("MOD-003 Side"), one of the Tenant's, which items link to. `min` and `max` count quantities.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $code unique per Tenant
 * @property string $name as the popup's group heading shows it, "Side"
 * @property string $full_name "Side Upgrade"
 * @property int $min
 * @property int $max
 * @property int $slot the popup's column, 1 to 4
 * @property bool $takeaway_only offered on takeaway only (Packaging)
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, ModifierOption> $options
 */
final class ModifierGroup extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    /** The popup's columns, left to right. */
    public const SLOTS = 4;

    /** The most choices a group takes. */
    public const MAX_CHOICES = 20;

    protected $fillable = ['code', 'name', 'full_name', 'min', 'max', 'slot', 'takeaway_only', 'active'];

    protected $attributes = ['takeaway_only' => false, 'active' => true];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'min' => 'integer',
            'max' => 'integer',
            'slot' => 'integer',
            'takeaway_only' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** @return HasMany<ModifierOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ModifierOption::class)->orderBy('sort')->orderBy('code');
    }

    /**
     * The group as the domain prices and checks a selection with (App\Domain\Menu), for an item that does or does
     * not require it, with its active options.
     */
    public function toDomain(bool $required): DomainModifierGroup
    {
        return new DomainModifierGroup($this->id, $this->min, $this->max, $required, $this->options
            ->where('active', true)
            ->map(fn (ModifierOption $option) => new DomainModifierOption($option->id, Money::sen($option->price), $option->takes_quantity))
            ->values()
            ->all());
    }
}
