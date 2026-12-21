<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimMenuCombo extends WarehouseModel
{
    protected $table = 'core.dim_menu_combos';

    protected $primaryKey = 'product_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'bundle_price' => 'decimal:2',
            'max_slots' => 'integer',
            'slot_count' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'refreshed_at' => 'datetime',
        ];
    }
}
