<?php

namespace App\Models\Core;

use App\Models\WarehouseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FctOrderItem extends WarehouseModel
{
    protected $table = 'core.fct_order_items';

    protected $primaryKey = 'order_item_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'ordered_at' => 'datetime',
            'ingested_at' => 'datetime',
            'updated_at' => 'datetime',
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'line_total_amount' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(FctOrder::class, 'order_key', 'order_key');
    }
}
