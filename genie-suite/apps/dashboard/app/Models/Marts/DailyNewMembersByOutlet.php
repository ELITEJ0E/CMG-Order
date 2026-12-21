<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * Members who joined each day, by the outlet and channel of their first order
 * (step 18). Members with no order yet have an empty outlet and channel.
 */
class DailyNewMembersByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_new_members_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'new_members' => 'integer',
        ];
    }
}
