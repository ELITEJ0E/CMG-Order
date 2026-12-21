<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimProductListPrice extends WarehouseModel
{
    protected $table = 'core.dim_product_list_prices';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sort_order' => 'integer',
            'refreshed_at' => 'datetime',
        ];
    }
}
