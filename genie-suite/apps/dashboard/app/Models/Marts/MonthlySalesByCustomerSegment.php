<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MonthlySalesByCustomerSegment extends WarehouseModel
{
    protected $table = 'marts.mart_monthly_sales_by_customer_segment';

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
