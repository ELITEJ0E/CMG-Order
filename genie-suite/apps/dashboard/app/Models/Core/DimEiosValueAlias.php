<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimEiosValueAlias extends WarehouseModel
{
    protected $table = 'core.dim_eios_value_aliases';

    public $incrementing = false;

    public $timestamps = false;
}
