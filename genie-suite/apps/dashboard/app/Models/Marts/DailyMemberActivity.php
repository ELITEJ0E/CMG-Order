<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyMemberActivity extends WarehouseModel
{
    protected $table = 'marts.mart_daily_member_activity';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'new_members' => 'integer',
            'returning_members' => 'integer',
            'total_active_members' => 'integer',
        ];
    }
}
