<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Portal-side view of a line of an Order (`order_lines`, owned by the API): the
 * menu item, its name and chosen options' names when it was ordered, and its
 * unit price and net in sen.
 */
class OrderLine extends Model
{
    use SoftDeletes;

    protected $table = 'order_lines';

    protected function casts(): array
    {
        return ['options' => 'array', 'qty' => 'integer', 'unit_price' => 'integer', 'net' => 'integer'];
    }

    /**
     * Its share of each refund by items (App\Orders\RefundOrder).
     *
     * @return HasMany<OrderRefundLine, $this>
     */
    public function refundLines(): HasMany
    {
        return $this->hasMany(OrderRefundLine::class);
    }

    /** How many of it have been refunded: the sum of its refund lines (loaded when not yet). */
    public function refundedQty(): int
    {
        return (int) $this->refundLines->sum('qty');
    }
}
