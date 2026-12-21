<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Menu extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['status' => 'boolean'];
    }

    /**
     * The menu a store serves: its business's live menu for the store's tier. The
     * mini program shows it, and orders at the store are priced from it.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function servedAt(Builder $query, Store $store): void
    {
        $query->where('business_id', $store->business_id)
            ->where('status', true)
            ->whereHas('tiers', fn ($q) => $q->where('tier', $store->tier));
    }

    /**
     * @return HasMany<MenuTier, $this>
     */
    public function tiers(): HasMany
    {
        return $this->hasMany(MenuTier::class);
    }

    /**
     * @return HasMany<MenuCategory, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class)->orderBy('sort_order');
    }
}
