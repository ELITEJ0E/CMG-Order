<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyActiveMembers extends WarehouseModel
{
    protected $table = 'marts.mart_daily_active_members';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'returning_members' => 'integer',
            'active_members' => 'integer',
            'total_members' => 'integer',
            'refreshed_at' => 'datetime',
        ];
    }
}
