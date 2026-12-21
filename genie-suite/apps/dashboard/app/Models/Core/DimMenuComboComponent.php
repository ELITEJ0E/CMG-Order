<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimMenuComboComponent extends WarehouseModel
{
    protected $table = 'core.dim_menu_combo_components';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'bundle_price' => 'decimal:2',
            'slot_sort' => 'integer',
            'qty' => 'integer',
            'unit_price' => 'decimal:2',
            'refreshed_at' => 'datetime',
        ];
    }
}
