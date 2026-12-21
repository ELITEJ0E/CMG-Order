<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimProduct extends WarehouseModel
{
    protected $table = 'core.dim_products';

    protected $primaryKey = 'product_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'ingested_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
