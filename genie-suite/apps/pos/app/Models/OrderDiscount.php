<?php

namespace App\Models;

use App\Domain\Order\DiscountLevel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A discount on an order as sold, projected from the order's document (App\Sync\OrderStore) for reports: the device's
 * code, name and terms, and what it takes off the bill.
 *
 * @property string $order_id
 * @property string $discount_id
 * @property int $tenant_id
 * @property int $position
 * @property string $code
 * @property string $name
 * @property DiscountLevel $level
 * @property int|null $percent_bp
 * @property int|null $amount sen
 * @property int|null $cap sen
 * @property string|null $category_id
 * @property int $taken sen
 * @property string|null $line_id the line an item discount comes off
 */
final class OrderDiscount extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    /** Keyed by (order_id, discount_id): written only by App\Sync\OrderStore, which replaces an order's discounts whole. */
    protected $primaryKey = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'position' => 'integer',
            'level' => DiscountLevel::class,
            'percent_bp' => 'integer',
            'amount' => 'integer',
            'cap' => 'integer',
            'taken' => 'integer',
        ];
    }
}
