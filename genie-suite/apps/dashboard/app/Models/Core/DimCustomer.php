<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimCustomer extends WarehouseModel
{
    protected $table = 'core.dim_customers';

    protected $primaryKey = 'customer_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'ingested_at' => 'datetime',
            'joined_at' => 'datetime',
            'last_visit' => 'datetime',
            'loyalty_points' => 'integer',
            'lifetime_spend' => 'decimal:2',
            'is_active' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }
}
