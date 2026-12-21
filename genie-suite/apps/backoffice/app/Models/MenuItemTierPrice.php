<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base price of a menu item for a given store tier. The final price a customer
 * pays is this tier price plus any selected modifier charges.
 */
#[Fillable(['menu_item_id', 'tier', 'price'])]
class MenuItemTierPrice extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['tier' => 'integer', 'price' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
