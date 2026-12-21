<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A refund staff recorded on a paid order (`order_refunds`, migrated by the API):
 * money they gave back themselves, in sen. `uuid` is the refund's ID (the form's
 * `refund_id`), its OrderRefunded's key. A refund by items has its lines; a
 * refund by amount has none. App\Orders\RefundOrder writes it.
 */
class OrderRefund extends Model
{
    use SoftDeletes;

    /** Given back by hand (cash at the counter, a transfer). Slice C adds `gateway`. */
    public const MANUAL = 'manual';

    protected $table = 'order_refunds';

    protected function casts(): array
    {
        return ['amount' => 'integer', 'refunded_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    /**
     * In the order's line order.
     *
     * @return HasMany<OrderRefundLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderRefundLine::class)->orderBy('order_line_id');
    }

    /**
     * Who recorded it; null once the user is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }
}
