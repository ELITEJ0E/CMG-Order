<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class MemberVisitFrequency extends WarehouseModel
{
    protected $table = 'marts.mart_member_visit_frequency';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'gap_days' => 'integer',
            'is_returning' => 'boolean',
        ];
    }
}
