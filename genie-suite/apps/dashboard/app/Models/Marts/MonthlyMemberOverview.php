<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MonthlyMemberOverview extends WarehouseModel
{
    protected $table = 'marts.mart_monthly_member_overview';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'new_members' => 'integer',
            'period_returning_members' => 'integer',
            'repeat_visit_rate' => 'float',
            'avg_spend_per_visit' => 'float',
            'avg_clv' => 'float',
            'refreshed_at' => 'datetime',
        ];
    }
}
