<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;

class DimOutlet extends WarehouseModel
{
    protected $table = 'core.dim_outlets';

    protected $primaryKey = 'outlet_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'ingested_at' => 'datetime',
            'updated_at' => 'datetime',
            'start_operation_date' => 'date',
            'stop_operation_date' => 'date',
        ];
    }

    /** The region the outlet reports under: the tenant's override, else the source's. */
    public function region(): ?string
    {
        if (filled($this->override_region)) {
            return (string) $this->override_region;
        }

        return filled($this->region_name) ? (string) $this->region_name : null;
    }

    /** The outlet's name as the tenant shows it. */
    public function displayedName(): string
    {
        return filled($this->display_name) ? (string) $this->display_name : (string) $this->outlet_name;
    }
}
