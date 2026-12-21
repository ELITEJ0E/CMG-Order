<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class CustomerRfm extends WarehouseModel
{
    protected $table = 'marts.mart_customer_rfm';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'last_visit_date' => 'date',
            'recency_days' => 'integer',
            'frequency_visits' => 'integer',
            'net_sales_12m' => 'decimal:2',
            'recency_score' => 'integer',
            'frequency_score' => 'integer',
        ];
    }
}
