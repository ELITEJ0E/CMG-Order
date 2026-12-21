<?php

namespace App\Customer\Orders;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An Order Refund (slice 12d, D11): one `OrderRefunded` event's refund of a POS Order, with its lines. Each counts
 * once, whenever it arrives, and the order's refunds together never count for more than it collected, so `counted` may
 * be less than the `refund_total` sent. `pos_orders.refunded` is the sum of what counted.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $pos_order_id
 * @property string $event_id
 * @property int $order_version
 * @property int $refund_total in sen, as sent
 * @property int $counted in sen
 * @property Carbon $refunded_at
 * @property Carbon $created_at
 * @property-read Collection<int, PosOrderRefundLine> $lines
 */
class PosOrderRefund extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_version' => 'integer',
            'refund_total' => 'integer',
            'counted' => 'integer',
            'refunded_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<PosOrderRefundLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PosOrderRefundLine::class)->orderBy('position');
    }
}
