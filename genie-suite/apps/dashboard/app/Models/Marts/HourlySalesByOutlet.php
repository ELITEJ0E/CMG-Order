<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_hourly_sales_by_outlet to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 */
class HourlySalesByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_serving_hourly_sales_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'hour' => 'integer',
            'gross_sales' => 'decimal:2',
            'amount_collected' => 'decimal:2',
            'total_orders' => 'integer',
            'net_sales' => 'decimal:2',
            'avg_order_value' => 'decimal:2',
            'total_discounts' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
        ];
    }
}
