<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An item's link to one of its modifier groups: whether the item requires it even when the group's min is 0, and the
 * options chosen when the item's popup opens (the prototype's `defs`) when they differ from the group's own defaults.
 * Written only through Item::linkModifierGroups(), which raises the catalogue revision.
 *
 * @property int $tenant_id
 * @property string $item_id
 * @property string $modifier_group_id
 * @property bool $required
 * @property list<array{option_id: string, quantity: int}>|null $default_options null for the group's own defaults
 * @property int $sort
 * @property-read Item $item
 * @property-read ModifierGroup $modifierGroup
 */
final class ItemModifierGroup extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = null;

    protected $attributes = ['required' => false, 'sort' => 0];

    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'required' => 'boolean', 'sort' => 'integer'];
    }

    /**
     * Its own defaults, each `{option_id, quantity}` in that order: jsonb keeps keys in its own order.
     *
     * @return Attribute<list<array{option_id: string, quantity: int}>|null, list<array{option_id: string, quantity?: int}>|null>
     */
    protected function defaultOptions(): Attribute
    {
        return Attribute::make(
            get: fn (?string $json): ?array => $json === null ? null : array_map(
                fn (array $default): array => ['option_id' => (string) $default['option_id'], 'quantity' => (int) $default['quantity']],
                json_decode($json, true, flags: JSON_THROW_ON_ERROR),
            ),
            set: fn (?array $defaults): ?string => $defaults === null ? null : json_encode(array_map(
                fn (array $default): array => ['option_id' => $default['option_id'], 'quantity' => (int) ($default['quantity'] ?? 1)],
                array_values($defaults),
            ), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * The options the popup opens with: the item's own, or else the group's defaults; only active options of the
     * group. Needs `modifierGroup` with its options.
     *
     * @return list<array{option_id: string, quantity: int}>
     */
    public function effectiveDefaults(): array
    {
        $options = $this->modifierGroup->options->where('active', true);

        if ($this->default_options === null) {
            return $options->where('is_default', true)->map(fn (ModifierOption $option): array => ['option_id' => $option->id, 'quantity' => 1])->values()->all();
        }

        return array_values(array_filter($this->default_options, fn (array $default): bool => $options->contains('id', $default['option_id'])));
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<ModifierGroup, $this> */
    public function modifierGroup(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class);
    }
}
