<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * mart_hourly_menu_performance_by_outlet to the last Sync, through its serving view: Closed Days from the
 * batch mart and the Open Days after the Watermark from the speed layer.
 */
class HourlyMenuPerformanceByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_serving_hourly_menu_performance_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'hour' => 'integer',
            'outlet_id' => 'string',
            'outlet_name' => 'string',
            'product_id' => 'string',
            'product_name' => 'string',
            'category_name' => 'string',
            'quantity' => 'integer',
            'gross_amount' => 'decimal:2',
            'ideal_food_cost' => 'decimal:2',
            'gross_profit' => 'decimal:2',
            'gross_margin_pct' => 'decimal:4',
            'ideal_cost_complete' => 'boolean',
        ];
    }
}
