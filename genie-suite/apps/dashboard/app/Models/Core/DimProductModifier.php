<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimProductModifier extends WarehouseModel
{
    protected $table = 'core.dim_product_modifiers';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'flat_upcharge' => 'decimal:2',
            'is_default' => 'boolean',
            'group_sort' => 'integer',
            'modifier_sort' => 'integer',
            'refreshed_at' => 'datetime',
        ];
    }
}
