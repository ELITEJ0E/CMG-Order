<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyInventoryItems extends WarehouseModel
{
    protected $table = 'marts.mart_daily_inventory_items';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'ending_quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'ending_value' => 'decimal:2',
            'wastage_quantity' => 'decimal:3',
            'wastage_value' => 'decimal:2',
            'food_cost' => 'decimal:2',
        ];
    }
}
