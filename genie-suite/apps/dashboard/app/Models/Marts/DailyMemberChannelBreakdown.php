<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyMemberChannelBreakdown extends WarehouseModel
{
    protected $table = 'marts.mart_daily_member_channel_breakdown';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'member_count' => 'integer',
            'total_orders' => 'integer',
            'gross_sales' => 'decimal:2',
            'net_sales' => 'decimal:2',
        ];
    }
}
