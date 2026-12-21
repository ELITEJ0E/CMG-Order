<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyLoyaltyPoints extends WarehouseModel
{
    protected $table = 'marts.mart_daily_loyalty_points';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'points_earned' => 'integer',
            'points_redeemed' => 'integer',
            'transactions' => 'integer',
        ];
    }
}
