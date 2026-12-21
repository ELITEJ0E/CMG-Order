<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MemberMonthlyMix extends WarehouseModel
{
    protected $table = 'marts.mart_member_monthly_mix';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'new_members' => 'integer',
            'returning_members' => 'integer',
            'total_active_members' => 'integer',
        ];
    }
}
