<?php

namespace App\Models;

use App\Domain\Order\LineStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of an order as sold, projected from the order's document (App\Sync\OrderStore) for reports: the item's code,
 * name and price and each option's name and price as the device sold them, in sen.
 *
 * @property string $order_id
 * @property string $id unique within its order
 * @property int $tenant_id
 * @property int $position
 * @property string $item_id
 * @property string $item_code
 * @property string $category_id
 * @property string $name
 * @property int $item_price
 * @property int $unit_price item price plus the options
 * @property int $quantity
 * @property list<array{group_id: string, option_id: string, name: string, price: int, quantity: int}> $options
 * @property string $note
 * @property bool $takeaway
 * @property LineStatus $status
 * @property string|null $discount_id the item discount pinned to it
 * @property string|null $round_id the kitchen round that sent it
 * @property string|null $void_reason a voided line's
 */
final class OrderLine extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    /** Keyed by (order_id, id): written only by App\Sync\OrderStore, which replaces an order's lines whole. */
    protected $primaryKey = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'position' => 'integer',
            'item_price' => 'integer',
            'unit_price' => 'integer',
            'quantity' => 'integer',
            'options' => 'array',
            'takeaway' => 'boolean',
            'status' => LineStatus::class,
        ];
    }
}
