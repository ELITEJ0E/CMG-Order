<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_daily_order_cancellations_by_outlet to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 */
class DailyOrderCancellationsByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_serving_daily_order_cancellations_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'cancel_refund_amount' => 'decimal:2',
            'cancel_refund_orders' => 'integer',
        ];
    }
}
