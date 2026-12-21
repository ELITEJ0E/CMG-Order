<?php

namespace App\Models;

use App\Catalog\CatalogRevision;
use App\Catalog\ChangesCatalog;
use App\Domain\Menu\Daypart;
use App\Domain\Menu\ItemBadge;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A menu item ("BUR-001 Classic Beef Burger"), one of the Tenant's, at one price at every outlet. Its modifier groups
 * are its links (ItemModifierGroup), each with the item's own defaults; whether an outlet sells it now is its
 * availability there (ItemAvailability).
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $category_id
 * @property string $code unique per Tenant
 * @property string $name
 * @property string|null $subcategory "Pasta" inside "Pizza & Pasta"
 * @property string|null $description
 * @property int $price sen
 * @property string|null $size
 * @property string|null $station the kitchen station its tickets go to
 * @property string|null $daypart_name
 * @property string|null $daypart_starts "HH:MM"
 * @property string|null $daypart_ends "HH:MM"
 * @property ItemBadge|null $badge
 * @property list<string>|null $combo_contents
 * @property string|null $image its photo's path on the `catalog_images` disk; set only through App\Catalog\ItemImages
 * @property int $sort
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Category $category
 * @property-read Collection<int, ItemModifierGroup> $modifierGroupLinks
 * @property-read Collection<int, ItemAvailability> $availability
 */
final class Item extends Model
{
    use BelongsToTenant;
    use ChangesCatalog;
    use HasUuids;

    protected $fillable = [
        'category_id', 'code', 'name', 'subcategory', 'description', 'price', 'size', 'station',
        'daypart_name', 'daypart_starts', 'daypart_ends', 'badge', 'combo_contents', 'sort', 'active',
    ];

    protected $attributes = ['sort' => 0, 'active' => true];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'price' => 'integer',
            'badge' => ItemBadge::class,
            'combo_contents' => 'array',
            'sort' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * Items in menu order: by their category's order, then their own. Selects only the items' columns.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inMenuOrder(Builder $query): void
    {
        $query->select('items.*')
            ->join('categories', 'categories.id', '=', 'items.category_id')
            ->orderBy('categories.sort')
            ->orderBy('categories.code')
            ->orderBy('items.sort')
            ->orderBy('items.code');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ItemModifierGroup, $this> */
    public function modifierGroupLinks(): HasMany
    {
        return $this->hasMany(ItemModifierGroup::class)->orderBy('sort');
    }

    /**
     * Its availability rows, at every outlet: constrain the eager load to one.
     *
     * @return HasMany<ItemAvailability, $this>
     */
    public function availability(): HasMany
    {
        return $this->hasMany(ItemAvailability::class);
    }

    public function daypart(): ?Daypart
    {
        return $this->daypart_name === null ? null : new Daypart($this->daypart_name, (string) $this->daypart_starts, (string) $this->daypart_ends);
    }

    /**
     * Make these the item's modifier groups, in this order, replacing any it had. The item is saved.
     *
     * @param  list<array{modifier_group_id: string, required: bool, default_options: list<array{option_id: string, quantity: int}>|null}>  $links
     */
    public function linkModifierGroups(array $links): void
    {
        ItemModifierGroup::query()->where('item_id', $this->id)->delete();

        foreach (array_values($links) as $sort => $link) {
            $this->modifierGroupLinks()->forceCreate([...$link, 'tenant_id' => $this->tenant_id, 'sort' => $sort]);
        }

        // Deleting goes around the model events, and an item that loses its last group creates none.
        app(CatalogRevision::class)->touchTenant($this->tenant_id);
        $this->unsetRelation('modifierGroupLinks');
    }
}
