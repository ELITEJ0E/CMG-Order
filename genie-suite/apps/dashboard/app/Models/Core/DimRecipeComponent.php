<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimRecipeComponent extends WarehouseModel
{
    protected $table = 'core.dim_recipe_components';

    protected $primaryKey = 'recipe_component_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'ingested_at' => 'datetime',
            'updated_at' => 'datetime',
            'recipe_value' => 'float',
        ];
    }
}
