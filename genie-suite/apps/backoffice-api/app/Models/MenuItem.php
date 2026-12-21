<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['status' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * Whether it is sold at a store: priced for the store's tier, and not switched
     * off there. Reads the loaded `tierPrices` and `storeOverrides`.
     */
    public function isSoldAt(Store $store): bool
    {
        return $this->storeOverrides->firstWhere('store_id', $store->id)?->available !== false
            && $this->tierPrices->firstWhere('tier', $store->tier) !== null;
    }

    /**
     * @return HasMany<MenuItemTierPrice, $this>
     */
    public function tierPrices(): HasMany
    {
        return $this->hasMany(MenuItemTierPrice::class);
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
