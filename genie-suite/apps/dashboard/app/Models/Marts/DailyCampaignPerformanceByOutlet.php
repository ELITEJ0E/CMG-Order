<?php

namespace App\Models\Marts;

use App\Models\WarehouseModel;

class DailyCampaignPerformanceByOutlet extends WarehouseModel
{
    protected $table = 'marts.mart_daily_campaign_performance_by_outlet';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'gross_sales' => 'decimal:2',
            'amount_collected' => 'decimal:2',
            'total_orders' => 'integer',
            'net_sales' => 'decimal:2',
            'avg_order_value' => 'decimal:2',
            'total_discounts' => 'decimal:2',
            'total_coupon_amount' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
        ];
    }
}
