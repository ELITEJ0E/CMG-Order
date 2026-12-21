<?php

namespace App\Models;

use App\Domain\Order\OrderStatus;
use App\Domain\Order\OrderType;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An order a device made, as the server keeps it (ADR-050). `document` is its state as App\Domain\Order\OrderReducer
 * answers it; the other columns and its lines are a projection of that document, written with it by
 * App\Sync\OrderStore, never on their own. Named by the UUIDv7 the device made.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $outlet_id
 * @property string $counter_id
 * @property string $device_id
 * @property OrderType $type
 * @property int $number
 * @property string $display_number "T1-0421"
 * @property Carbon $business_date the business day it was opened on: its number is unique in the counter's day
 * @property Carbon|null $closed_business_date the business day it was completed, cancelled or voided on: its Z-report's day
 * @property int|null $closed_change the number of the outlet's change that closed it: which Z-report counts it
 * @property OrderStatus $status
 * @property string $note
 * @property string|null $cancel_reason
 * @property string|null $void_reason
 * @property string|null $table_id a dine-in order's table
 * @property int|null $guests
 * @property Carbon|null $seated_at
 * @property Carbon|null $bill_printed_at the table shows Bill while it is set
 * @property string|null $bill_printed_by
 * @property string|null $merged_into the order a merged-away order went to
 * @property string|null $member_id the CDP's member the order earns for (B11); null for none or a capture
 * @property int $gross the device's figures, in sen
 * @property int $discount
 * @property int $net
 * @property int $service_charge
 * @property int $tax
 * @property int $total
 * @property int $rounding Σ the cash payments' 5-sen rounding
 * @property int $paid Σ what the payments collected
 * @property int $refunded Σ what the refunds paid back
 * @property string|null $receipt_token the e-receipt's, /r/{token}
 * @property bool $flagged whether it has any flag for the Back Office
 * @property bool $in_kitchen whether the kitchen still has a round of it not collected (B12a)
 * @property string $opened_by
 * @property Carbon $opened_at
 * @property Carbon|null $held_at
 * @property Carbon|null $closed_at
 * @property string|null $closed_by who completed, cancelled, voided or merged it
 * @property Carbon $changed_at
 * @property int $revision
 * @property int $last_change the number of the outlet's change that last wrote it: the pipeline's cursor (B13)
 * @property array<string, mixed> $document
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Order extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'type' => OrderType::class,
            'number' => 'integer',
            'business_date' => 'date',
            'closed_business_date' => 'date',
            'closed_change' => 'integer',
            'status' => OrderStatus::class,
            'gross' => 'integer',
            'discount' => 'integer',
            'net' => 'integer',
            'service_charge' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'rounding' => 'integer',
            'paid' => 'integer',
            'refunded' => 'integer',
            'flagged' => 'boolean',
            'in_kitchen' => 'boolean',
            'opened_at' => 'datetime',
            'held_at' => 'datetime',
            'guests' => 'integer',
            'seated_at' => 'datetime',
            'bill_printed_at' => 'datetime',
            'closed_at' => 'datetime',
            'changed_at' => 'datetime',
            'revision' => 'integer',
            'last_change' => 'integer',
            'document' => 'array',
        ];
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('position');
    }

    /** @return HasMany<OrderDiscount, $this> */
    public function discounts(): HasMany
    {
        return $this->hasMany(OrderDiscount::class)->orderBy('position');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('taken_at');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('refunded_at');
    }

    /** @return HasMany<OrderFlag, $this> */
    public function flags(): HasMany
    {
        return $this->hasMany(OrderFlag::class)->orderBy('id');
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
