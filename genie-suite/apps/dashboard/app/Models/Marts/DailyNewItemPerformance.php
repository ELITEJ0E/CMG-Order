<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyNewItemPerformance extends WarehouseModel
{
    protected $table = 'marts.mart_daily_new_item_performance';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'outlet_id' => 'string',
            'outlet_name' => 'string',
            'product_id' => 'string',
            'first_sale_date' => 'date',
            'gross_amount' => 'decimal:2',
            'quantity' => 'integer',
            'ideal_food_cost' => 'decimal:2',
            'gross_profit' => 'decimal:2',
            'gross_margin_pct' => 'decimal:4',
        ];
    }
}
