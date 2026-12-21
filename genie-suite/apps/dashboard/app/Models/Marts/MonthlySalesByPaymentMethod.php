<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_monthly_sales_by_payment_method to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 * A month still open has a batch row and a speed row per key: always sum.
 */
class MonthlySalesByPaymentMethod extends WarehouseModel
{
    protected $table = 'marts.mart_serving_monthly_sales_by_payment_method';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'datetime',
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
