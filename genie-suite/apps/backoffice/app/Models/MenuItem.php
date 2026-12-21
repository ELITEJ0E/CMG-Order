<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['menu_category_id', 'name', 'description', 'image', 'status', 'sort_order'])]
class MenuItem extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MenuCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    /**
     * Base price per store tier.
     *
     * @return HasMany<MenuItemTierPrice, $this>
     */
    public function tierPrices(): HasMany
    {
        return $this->hasMany(MenuItemTierPrice::class)->orderBy('tier');
    }

    /**
     * @return HasMany<ModifierGroup, $this>
     */
    public function modifierGroups(): HasMany
    {
        return $this->hasMany(ModifierGroup::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<MenuItemAvailability, $this>
     */
    public function availabilities(): HasMany
    {
        return $this->hasMany(MenuItemAvailability::class);
    }

    /**
     * @return HasMany<MenuItemStoreOverride, $this>
     */
    public function storeOverrides(): HasMany
    {
        return $this->hasMany(MenuItemStoreOverride::class);
    }
}
