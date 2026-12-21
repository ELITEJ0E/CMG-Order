<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MonthlyFoodCostByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_monthly_food_cost_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'datetime',
            'food_cost' => 'decimal:2',
        ];
    }
}
