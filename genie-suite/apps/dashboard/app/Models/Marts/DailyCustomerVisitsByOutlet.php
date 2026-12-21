<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyCustomerVisitsByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_customer_visits_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
        ];
    }
}
