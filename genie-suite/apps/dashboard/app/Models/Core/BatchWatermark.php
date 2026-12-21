<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

/** Each Tenant's Watermark: the last Closed Day the nightly batch build finalised. */
class BatchWatermark extends WarehouseModel
{
    protected $table = 'core.batch_watermark';

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'closed_through_date' => 'date',
            'refreshed_at' => 'datetime',
        ];
    }
}
