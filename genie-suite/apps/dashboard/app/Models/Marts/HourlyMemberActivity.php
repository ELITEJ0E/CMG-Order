<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class HourlyMemberActivity extends WarehouseModel
{
    protected $table = 'marts.mart_hourly_member_activity';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'hour' => 'integer',
            'member_orders' => 'integer',
        ];
    }
}
