<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Portal-side view of a mini program order (`orders`, owned and migrated by the
 * API, which stores it as it is placed and paid). Money is in sen. `number` is
 * the business's own sequence; `uuid` the order's ID. Points as money off come
 * off the subtotal before the charges: `total` = `subtotal` − `points_discount`
 * + `service_charge` + `tax`. Staff cancel or void it here (App\Orders):
 * `cancelled_at`, `voided_at`, `closed_by`, `close_reason`; and refund it, in
 * full or in part (its `refunds`; `refunded` is their sum, in sen).
 *
 * Nothing is mass assignable: what the portal changes on an order, it changes
 * with `forceFill` in a transaction that locks the order.
 */
class Order extends Model
{
    use SoftDeletes;

    /** Business dates and times are Malaysia time, as the CDP's `business_date` (the API's OrderEvents). */
    public const TIMEZONE = 'Asia/Kuala_Lumpur';

    /** The state of a paid order with refunds, among states(): it is still `paid`. */
    public const PART_REFUNDED = 'part_refunded';

    protected $table = 'orders';

    /** As the column's default: nothing refunded. */
    protected $attributes = ['refunded' => 0];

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
            'refunded' => 'integer',
            'client_total' => 'integer',
            'placed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * The states the portal shows and filters by, in the filter's order: the
     * order's status, but for a paid order with refunds ("Part refunded", after
     * Paid).
     *
     * @return array<string, string> state => label
     */
    public static function states(): array
    {
        $states = [];
        foreach (OrderStatus::cases() as $status) {
            $states[$status->value] = $status->label();
            if ($status === OrderStatus::Paid) {
                $states[self::PART_REFUNDED] = 'Part refunded';
            }
        }

        return $states;
    }

    /** Its state among states(). */
    public function state(): string
    {
        return $this->status === OrderStatus::Paid && $this->refunded > 0 ? self::PART_REFUNDED : $this->status->value;
    }

    /**
     * Orders in a state among states().
     *
     * @param  Builder<Order>  $query
     */
    public function scopeInState(Builder $query, string $state): void
    {
        match ($state) {
            OrderStatus::Paid->value => $query->where('status', OrderStatus::Paid)->where('refunded', 0),
            self::PART_REFUNDED => $query->where('status', OrderStatus::Paid)->where('refunded', '>', 0),
            default => $query->where('status', $state),
        };
    }

    /** Whether staff may cancel it: placed and never paid (App\Orders\CancelOrder). */
    public function canCancel(): bool
    {
        return $this->status === OrderStatus::Placed;
    }

    /** Whether staff may void it: paid, and nothing refunded yet (App\Orders\VoidOrder). */
    public function canVoid(): bool
    {
        return $this->status === OrderStatus::Paid && $this->refunded === 0;
    }

    /** Whether staff may refund it: paid, with something paid and not yet refunded (App\Orders\RefundOrder). */
    public function canRefund(): bool
    {
        return $this->status === OrderStatus::Paid && $this->total > 0 && $this->left() > 0;
    }

    /** What is left to refund, in sen: `total` − `refunded`. */
    public function left(): int
    {
        return $this->total - $this->refunded;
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
     * In the order the API numbers them in its events (`line_id` 1, 2, …).
     *
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('id');
    }

    /**
     * Who cancelled or voided it (`closed_by`); null when not closed, or the user is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * Its refunds, oldest first.
     *
     * @return HasMany<OrderRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(OrderRefund::class)->orderBy('id');
    }

    /**
     * The events it owes Genie's CDP, oldest first. The API records the
     * completion and sends them all; the portal records the void and the
     * refunds (App\Orders\FollowUpEvents).
     *
     * @return HasMany<CdpEvent, $this>
     */
    public function cdpEvents(): HasMany
    {
        return $this->hasMany(CdpEvent::class)->orderBy('id');
    }
}
