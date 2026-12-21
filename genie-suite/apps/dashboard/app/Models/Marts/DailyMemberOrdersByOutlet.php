<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * Each member's complete orders per day, outlet, channel and tier, with their
 * net sales and the points earned and redeemed on them (step 18).
 */
class DailyMemberOrdersByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_member_orders_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'orders' => 'integer',
            'net_sales' => 'decimal:2',
            'points_earned' => 'integer',
            'points_redeemed' => 'integer',
        ];
    }
}
