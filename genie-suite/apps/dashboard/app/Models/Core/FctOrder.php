<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FctOrder extends WarehouseModel
{
    protected $table = 'core.fct_orders';

    protected $primaryKey = 'order_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'ordered_at' => 'datetime',
            'submitted_at' => 'datetime',
            'kitchen_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
            'ingested_at' => 'datetime',
            'updated_at' => 'datetime',
            'gross_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'total_before_rounding_amount' => 'decimal:2',
            'rounding_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(FctOrderItem::class, 'order_key', 'order_key');
    }
}
