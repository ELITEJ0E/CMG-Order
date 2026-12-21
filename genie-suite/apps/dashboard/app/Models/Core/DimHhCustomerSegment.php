<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimHhCustomerSegment extends WarehouseModel
{
    protected $table = 'core.dim_hh_customer_segments';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'pct_of_member_base' => 'decimal:1',
            'indicative_members' => 'integer',
            'avg_order_value' => 'decimal:2',
            'visits_per_month' => 'decimal:1',
            'avg_basket_items' => 'decimal:1',
            'refreshed_at' => 'datetime',
        ];
    }
}
