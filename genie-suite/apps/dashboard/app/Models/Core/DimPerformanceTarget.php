<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimPerformanceTarget extends WarehouseModel
{
    protected $table = 'core.dim_performance_targets';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'target_value' => 'decimal:2',
            'higher_better' => 'boolean',
            'refreshed_at' => 'datetime',
        ];
    }
}
