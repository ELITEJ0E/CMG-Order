<?php

namespace App\Customer\Orders;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;

/**
 * An Order Line (slice 12d, D11): one of the lines of a POS Order's latest completion, as sent. A newer version
 * replaces them; the earlier ones stay in their POS events. Item, category and combo are the producer's IDs until a
 * menu API names them (D1, D13). No personal data.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $pos_order_id
 * @property int $order_version the order's version it came with (A4): the warehouse keeps only the current version's
 * @property int $position from 1, the line's place in the order
 * @property string $line_id
 * @property string $item_id
 * @property string|null $category_id
 * @property string|null $combo_id
 * @property int $qty
 * @property int $unit_price in sen
 * @property int $promotion_discount in sen
 * @property int $voucher_discount in sen
 * @property int $net in sen
 */
class PosOrderLine extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_version' => 'integer',
            'position' => 'integer',
            'qty' => 'integer',
            'unit_price' => 'integer',
            'promotion_discount' => 'integer',
            'voucher_discount' => 'integer',
            'net' => 'integer',
        ];
    }
}
