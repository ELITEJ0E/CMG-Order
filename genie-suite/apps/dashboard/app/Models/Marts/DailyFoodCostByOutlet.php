<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyFoodCostByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_food_cost_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'food_cost' => 'decimal:2',
            'ideal_food_cost' => 'decimal:2',
        ];
    }
}
