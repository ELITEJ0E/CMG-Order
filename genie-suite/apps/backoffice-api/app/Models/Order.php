<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A mini program order, priced by the API from the store's menu (App\Orders\OrderPricer).
 * Money is in sen. `uuid` is the order's ID from the browser (lowercase),
 * `number` the business's own sequence. Points as money off come off the
 * subtotal before the charges: `total` = `subtotal` − `points_discount` +
 * `service_charge` + `tax`.
 *
 * The portal cancels and voids orders (`cancelled_at`, `voided_at`, `closed_by`,
 * `close_reason`), writing them itself; the API only reads `status`.
 */
#[Fillable([
    'business_id', 'store_id', 'uuid', 'number', 'service_type', 'table_number', 'payment_channel',
    'member_id', 'status', 'subtotal', 'points_used', 'points_discount', 'service_charge', 'tax', 'total', 'client_total', 'placed_at', 'paid_at',
])]
class Order extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => OrderStatus::class,
            'subtotal' => 'integer',
            'points_used' => 'integer',
            'points_discount' => 'integer',
            'service_charge' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'client_total' => 'integer',
            'placed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * The store it was placed at, even if the store has since been removed.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /**
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('id');
    }

    /**
     * The events it owes Genie's CDP (App\Cdp\OrderEvents).
     *
     * @return HasMany<CdpEvent, $this>
     */
    public function cdpEvents(): HasMany
    {
        return $this->hasMany(CdpEvent::class)->orderBy('id');
    }

    /**
     * The points Genie's CDP holds or held on it (App\Orders\OrderPoints).
     *
     * @return HasMany<PointsHold, $this>
     */
    public function pointsHolds(): HasMany
    {
        return $this->hasMany(PointsHold::class)->orderBy('id');
    }
}
