<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class CustomerCohort extends WarehouseModel
{
    protected $table = 'marts.mart_customer_cohorts';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'cohort_month' => 'date',
            'period_offset' => 'integer',
            'cohort_size' => 'integer',
            'active_members' => 'integer',
            'retention_pct' => 'float',
        ];
    }
}
