<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimOutletGeo extends WarehouseModel
{
    protected $table = 'core.dim_outlet_geo';

    protected $primaryKey = 'outlet_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'updated_at' => 'datetime',
        ];
    }
}
