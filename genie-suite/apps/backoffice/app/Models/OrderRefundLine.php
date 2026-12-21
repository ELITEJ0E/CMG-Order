<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A line of an OrderRefund (`order_refund_lines`): how many of an order line it
 * refunded, and that line's share of the refund in sen (App\Orders\RefundShares).
 */
class OrderRefundLine extends Model
{
    use SoftDeletes;

    protected $table = 'order_refund_lines';

    protected function casts(): array
    {
        return ['qty' => 'integer', 'amount' => 'integer'];
    }

    /**
     * @return BelongsTo<OrderLine, $this>
     */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class)->withTrashed();
    }
}
