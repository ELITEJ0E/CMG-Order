<?php

namespace App\Customer\Orders;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Tenancy\BelongsToTenant;
use Database\Factories\PosOrderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The CDP's record of a completed order, from Genie POS or the Mini Program Backend (slice 5, D7). The producer owns
 * the order (ADR-018), but the CDP throws away none of what it is sent (slice 12d): its lines, payments, totals and each refund
 * are kept, and its events stay in the inbox. No personal data: a Member is referred to by ID only. What it earned and
 * spent in points is kept here by the Points Ledger, so All Transactions reads one table (D12). An order with a Member
 * is one of their Visits unless it was voided; one without is a Guest order.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $pos_order_id
 * @property string|null $member_id
 * @property int $order_version
 * @property string $outlet_id
 * @property Carbon $business_date
 * @property Carbon $completed_at
 * @property string $channel
 * @property string $order_type
 * @property int|null $items the sum of its lines' qty, null when its lines were not kept
 * @property int $gross in sen: the items before any discount, service charge or tax
 * @property int $promotion_discount in sen
 * @property int $voucher_discount in sen
 * @property int|null $service_charge in sen, null when not sent
 * @property int|null $tax in sen, null when not sent
 * @property int $collected in sen
 * @property int $cash_voucher_paid in sen, what the cash vouchers held on it paid (ADR-041)
 * @property int $refunded in sen, the sum of its refunds, at most collected
 * @property string $currency
 * @property bool $captured_offline
 * @property Carbon|null $voided_at
 * @property int $points_earned what it earned, less what its refunds, voids and changes took back
 * @property int $points_spent what was spent on it, less what was given back
 * @property string|null $tier the tier its Member earned at, null when it earned nothing
 * @property Carbon|null $points_expire_on
 * @property-read Member|null $member
 * @property-read Collection<int, PosOrderLine> $lines
 * @property-read Collection<int, PosOrderPayment> $payments
 * @property-read Collection<int, PosOrderRefund> $refunds
 */
#[UseFactory(PosOrderFactory::class)]
class PosOrder extends CustomerModel
{
    use BelongsToTenant;

    /** @use HasFactory<PosOrderFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected $attributes = ['refunded' => 0, 'points_earned' => 0, 'points_spent' => 0];

    protected function casts(): array
    {
        return [
            'business_date' => 'date:Y-m-d',
            'completed_at' => 'datetime',
            'gross' => 'integer',
            'promotion_discount' => 'integer',
            'voucher_discount' => 'integer',
            'service_charge' => 'integer',
            'tax' => 'integer',
            'items' => 'integer',
            'points_earned' => 'integer',
            'points_spent' => 'integer',
            'points_expire_on' => 'date:Y-m-d',
            'collected' => 'integer',
            'cash_voucher_paid' => 'integer',
            'refunded' => 'integer',
            'order_version' => 'integer',
            'captured_offline' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * What a row of All Transactions shows beyond the order's columns (slice 12d): its status, its Day Part, and its
     * Member's ID, kept when they are anonymised (HITL 10b).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAsRow(Builder $query): void
    {
        $query->select('pos_orders.*')
            ->selectRaw(OrderColumn::STATUS_SQL.' as status')
            ->selectRaw(OrderColumn::DayPart->sql().' as day_part')
            ->selectRaw(OrderColumn::MEMBER_CODE_SQL.' as member_code')
            ->selectRaw(OrderColumn::PAYMENTS_SQL.' as payment_methods');
    }

    /**
     * @return HasMany<PosOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PosOrderLine::class, 'pos_order_id', 'pos_order_id')->orderBy('position');
    }

    /**
     * In sen, what the order earns points and Tier spend on (ADR-041): what it collected less what was refunded, and
     * less what its cash vouchers paid unless the Tenant lets those earn.
     */
    public function earnable(bool $cashVouchersEarn): int
    {
        return max(0, $this->collected - $this->refunded - ($cashVouchersEarn ? 0 : (int) $this->cash_voucher_paid));
    }

    /**
     * @return HasMany<PosOrderPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PosOrderPayment::class, 'pos_order_id', 'pos_order_id')->orderBy('position');
    }

    /**
     * @return HasMany<PosOrderRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PosOrderRefund::class, 'pos_order_id', 'pos_order_id')->orderBy('refunded_at')->orderBy('id');
    }
}
