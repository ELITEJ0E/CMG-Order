<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyMemberOverview extends WarehouseModel
{
    protected $table = 'marts.mart_daily_member_overview';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'new_members' => 'integer',
            'visitor_members' => 'integer',
            'total_net_sales' => 'float',
            'receipt_count' => 'integer',
            'refreshed_at' => 'datetime',
        ];
    }
}
