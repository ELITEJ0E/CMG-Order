<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyCustomerAcquisition extends WarehouseModel
{
    protected $table = 'marts.mart_daily_customer_acquisition';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'new_members' => 'integer',
            'second_visit_members' => 'integer',
            'first_visit_spend_total' => 'decimal:2',
        ];
    }
}
