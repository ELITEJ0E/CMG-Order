<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A menu belongs to a business and is assigned to numeric store tiers. Stores
 * display the menu whose tier matches their own.
 */
#[Fillable(['business_id', 'name', 'image', 'status'])]
class Menu extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['status' => 'boolean'];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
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
