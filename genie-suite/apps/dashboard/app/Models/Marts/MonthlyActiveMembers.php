<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MonthlyActiveMembers extends WarehouseModel
{
    protected $table = 'marts.mart_monthly_active_members';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'returning_members' => 'integer',
            'active_members' => 'integer',
            'total_members' => 'integer',
            'active_percent' => 'float',
            'return_cycle_p25' => 'float',
            'return_cycle_p75' => 'float',
            'refreshed_at' => 'datetime',
        ];
    }
}
