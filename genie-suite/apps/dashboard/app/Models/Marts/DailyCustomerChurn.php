<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyCustomerChurn extends WarehouseModel
{
    protected $table = 'marts.mart_daily_customer_churn';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'at_risk_members' => 'integer',
            'churned_members' => 'integer',
            'reactivated_members' => 'integer',
            'total_members' => 'integer',
        ];
    }
}
