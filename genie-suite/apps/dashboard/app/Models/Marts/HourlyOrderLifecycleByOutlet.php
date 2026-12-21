<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_hourly_order_lifecycle_by_outlet to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 */
class HourlyOrderLifecycleByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_serving_hourly_order_lifecycle_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'hour' => 'integer',
            'queue_seconds_sum' => 'float',
            'queue_order_count' => 'integer',
            'prep_seconds_sum' => 'float',
            'prep_order_count' => 'integer',
            'serve_seconds_sum' => 'float',
            'serve_order_count' => 'integer',
            'wait_seconds_sum' => 'float',
            'wait_order_count' => 'integer',
            'delivery_seconds_sum' => 'float',
            'delivery_order_count' => 'integer',
        ];
    }
}
