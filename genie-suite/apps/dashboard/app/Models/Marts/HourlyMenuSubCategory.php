<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_hourly_menu_subcategory to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 */
class HourlyMenuSubCategory extends WarehouseModel
{
    protected $table = 'marts.mart_serving_hourly_menu_subcategory';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'hour' => 'integer',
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
