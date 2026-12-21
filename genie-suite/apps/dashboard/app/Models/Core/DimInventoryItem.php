<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimInventoryItem extends WarehouseModel
{
    protected $table = 'core.dim_inventory_items';

    protected $primaryKey = 'inventory_item_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'ingested_at' => 'datetime',
            'updated_at' => 'datetime',
            'unit_price' => 'float',
            'cost_per_recipe_uom' => 'float',
        ];
    }
}
