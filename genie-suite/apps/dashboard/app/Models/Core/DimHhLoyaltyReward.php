<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimHhLoyaltyReward extends WarehouseModel
{
    protected $table = 'core.dim_hh_loyalty_rewards';

    protected $primaryKey = 'reward_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'face_value' => 'decimal:2',
            'reward_cost' => 'decimal:2',
            'refreshed_at' => 'datetime',
        ];
    }
}
