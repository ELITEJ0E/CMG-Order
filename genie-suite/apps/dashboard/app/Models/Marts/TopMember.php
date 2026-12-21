<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class TopMember extends WarehouseModel
{
    protected $table = 'marts.mart_top_members';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'net_sales' => 'decimal:2',
            'orders' => 'integer',
            'lifetime_net_sales' => 'decimal:2',
            'lifetime_visit_days' => 'integer',
            'lifetime_last_visit_date' => 'date',
            'member_since' => 'date',
        ];
    }
}
