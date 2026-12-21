<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyLoyaltyTiers extends WarehouseModel
{
    protected $table = 'marts.mart_daily_loyalty_tiers';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'member_count' => 'integer',
            'total_orders' => 'integer',
            'gross_sales' => 'decimal:2',
            'net_sales' => 'decimal:2',
            'avg_order_value' => 'decimal:2',
        ];
    }
}
