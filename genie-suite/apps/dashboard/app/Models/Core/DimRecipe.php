<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimRecipe extends WarehouseModel
{
    protected $table = 'core.dim_recipes';

    protected $primaryKey = 'recipe_key';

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
