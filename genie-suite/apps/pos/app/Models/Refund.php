<?php

namespace App\Models;

use App\Domain\Refund\RefundKind;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A refund on an order as the device made it, projected from the order's document (App\Sync\OrderStore) for the
 * drawer and reports (B8). Final once made: rows are only added.
 *
 * @property string $order_id
 * @property string $id unique within its order (UUIDv7, made by the device)
 * @property int $tenant_id
 * @property string $outlet_id
 * @property RefundKind $kind units of the order's lines (`sale`), or one payment it did not need (`payment`)
 * @property list<array{line_id: string, quantity: int}> $lines
 * @property int|null $gross the refund's figures as the device showed them; null for a payment refund
 * @property int|null $discount
 * @property int|null $net
 * @property int|null $service_charge
 * @property int|null $tax
 * @property int|null $total
 * @property int $amount sen of the order's money it settles
 * @property int $rounding cash's 5-sen rounding of its cash parts
 * @property int $refunded what was paid back: amount + rounding
 * @property list<array{payment_id: string, tender: string, amount: int, rounding: int}> $payments its parts
 * @property string $reason
 * @property string $staff_id
 * @property string|null $approved_by
 * @property Carbon $refunded_at
 * @property Carbon $business_date the business day it was made on
 * @property string $counter_id the counter of the device that made it
 * @property string|null $drawer_session_id the drawer session its cash came out of
 * @property string $command_id
 * @property int $change_number the number of the outlet's change that made it: which Z-report counts it
 */
final class Refund extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    /** Keyed by (order_id, id): written only by App\Sync\OrderStore. */
    protected $primaryKey = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'kind' => RefundKind::class,
            'lines' => 'array',
            'gross' => 'integer',
            'discount' => 'integer',
            'net' => 'integer',
            'service_charge' => 'integer',
            'tax' => 'integer',
            'total' => 'integer',
            'amount' => 'integer',
            'rounding' => 'integer',
            'refunded' => 'integer',
            'payments' => 'array',
            'refunded_at' => 'datetime',
            'business_date' => 'date',
            'change_number' => 'integer',
        ];
    }
}
