<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimHhLoyaltyTier extends WarehouseModel
{
    protected $table = 'core.dim_hh_loyalty_tiers';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'tier_rank' => 'integer',
            'qualification_points_12m' => 'integer',
            'equivalent_annual_spend_rm' => 'decimal:2',
            'points_earn_per_rm' => 'decimal:2',
            'validity_months' => 'integer',
            'refreshed_at' => 'datetime',
        ];
    }
}
