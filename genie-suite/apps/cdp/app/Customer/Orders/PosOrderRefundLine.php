<?php

namespace App\Customer\Orders;

use App\Customer\CustomerModel;

/**
 * A line of an Order Refund, as sent: which of the order's lines, how many, and how much (slice 12d, D11).
 *
 * @property int $id
 * @property int $pos_order_refund_id
 * @property int $position
 * @property string $line_id
 * @property int $qty
 * @property int $amount in sen
 */
class PosOrderRefundLine extends CustomerModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'qty' => 'integer', 'amount' => 'integer'];
    }
}
