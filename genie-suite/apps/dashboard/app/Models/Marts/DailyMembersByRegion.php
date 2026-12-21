<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyMembersByRegion extends WarehouseModel
{
    protected $table = 'marts.mart_daily_members_by_region';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'member_count' => 'integer',
            'member_receipts' => 'integer',
            'member_net_sales' => 'decimal:2',
            'total_receipts' => 'integer',
        ];
    }
}
