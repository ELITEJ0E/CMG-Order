<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

/**
 * For each day, the members Active a year before it and how many of them are
 * Active on it, by the outlet and joining channel of their band a year before
 * (step 18).
 */
class DailyMemberRetentionByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_member_retention_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'members_year_ago' => 'integer',
            'still_active' => 'integer',
        ];
    }
}
