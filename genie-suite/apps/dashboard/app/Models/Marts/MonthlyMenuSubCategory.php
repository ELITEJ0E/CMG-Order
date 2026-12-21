<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_monthly_menu_subcategory to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 * A month still open has a batch row and a speed row per key: always sum.
 */
class MonthlyMenuSubCategory extends WarehouseModel
{
    protected $table = 'marts.mart_serving_monthly_menu_subcategory';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'datetime',
            'outlet_id' => 'string',
            'outlet_name' => 'string',
            'subcategory' => 'string',
            'gross_amount' => 'decimal:2',
            'quantity' => 'integer',
            'ideal_food_cost' => 'decimal:2',
            'gross_profit' => 'decimal:2',
            'gross_margin_pct' => 'decimal:4',
        ];
    }
}
