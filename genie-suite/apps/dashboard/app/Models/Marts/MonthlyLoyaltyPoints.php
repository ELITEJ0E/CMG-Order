<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MonthlyLoyaltyPoints extends WarehouseModel
{
    protected $table = 'marts.mart_monthly_loyalty_points';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'datetime',
            'points_earned' => 'integer',
            'points_redeemed' => 'integer',
            'transactions' => 'integer',
        ];
    }
}
