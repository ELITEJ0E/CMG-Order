<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MonthlyLoyaltyTiers extends WarehouseModel
{
    protected $table = 'marts.mart_monthly_loyalty_tiers';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'datetime',
            'member_count' => 'integer',
            'total_orders' => 'integer',
            'gross_sales' => 'decimal:2',
            'net_sales' => 'decimal:2',
            'avg_order_value' => 'decimal:2',
        ];
    }
}
