<?php

namespace App\Customer\Vouchers;

use App\Customer\BusinessDay;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * A Voucher's limits on its use (HITL 31): how many times one Member uses it in a period, and how many times it is
 * used at one outlet in a day. The CDP enforces them when the app's backend holds a copy: a use is a completed order
 * that used a copy and did not give it back (a void or a full refund does), on the order's business day. A completion
 * is never refused (ApplyPosEvent), so one reported late, or after its hold lapsed, is counted all the same and can
 * pass a limit; the next hold is the one refused.
 *
 * - Uses per Member count the Member's completed orders only. Their holds on other orders are carts not yet paid: a
 *   new hold that would pass the limit with them lets the oldest go, as a hold takes a copy held on another order (D5).
 * - The daily cap per outlet counts the completed orders at the outlet that business day, and the other Members' holds
 *   there now, so orders completing together cannot pass it; for another use on an order (V14), the Member's own holds
 *   of it on that order too, as they stay.
 * - A test copy (Send to Test Members, HITL 63) counts toward neither: a test order uses up no Member's limit or
 *   outlet's cap, as test copies are left out of everything a Voucher counts.
 */
final class VoucherUses
{
    /**
     * Why the Voucher's limits stop the Member using it at the outlet now, or null when they do not. For another use
     * on an order (V14, `$keptOn`), the Member's holds of it kept on that order count toward the outlet's cap too.
     */
    public function notApplicable(Voucher $voucher, string $memberId, ?string $outletId, CarbonInterface $at, ?string $keptOn = null): ?NotApplicable
    {
        $today = BusinessDay::on($at);

        if ($voucher->uses_per_member !== null && $this->usedByMember($voucher, $memberId, $today) >= $voucher->uses_per_member) {
            return NotApplicable::UseLimitReached;
        }

        $kept = $keptOn === null ? 0 : $this->holds($voucher)->where('reservations.member_id', $memberId)->where('reservations.pos_order_id', $keptOn)->count();

        if ($voucher->daily_cap_per_outlet !== null && $outletId !== null && $this->usedAtOutlet($voucher, $memberId, $outletId, $today) + $kept >= $voucher->daily_cap_per_outlet) {
            return NotApplicable::OutletCapReached;
        }

        return null;
    }

    /**
     * Makes room under the Member's limit for one more hold on the order: lets go of their oldest holds of the Voucher
     * on other orders, as many as would pass it. False when there is no room even so, as its holds on this order (cash
     * vouchers, which add up) fill it. Call inside the hold's transaction, the Member's points locked.
     */
    public function makeRoom(Voucher $voucher, string $memberId, string $orderId, CarbonInterface $at): bool
    {
        if ($voucher->uses_per_member === null) {
            return true;
        }

        $room = $voucher->uses_per_member - $this->usedByMember($voucher, $memberId, BusinessDay::on($at)) - 1;
        $holds = $this->holds($voucher)->where('reservations.member_id', $memberId)
            ->orderBy('reservations.created_at')
            ->get(['reservations.id', 'reservations.pos_order_id']);
        $others = $holds->where('pos_order_id', '<>', $orderId);
        $excess = $holds->count() - $room;

        if ($excess <= 0) {
            return true;
        }

        if ($others->count() < $excess) {
            return false;
        }

        Reservation::query()->whereKey($others->take($excess)->modelKeys())
            ->update(['status' => ReservationStatus::Released, 'released_at' => now()]);

        return true;
    }

    private function usedByMember(Voucher $voucher, string $memberId, CarbonImmutable $today): int
    {
        return $this->used($voucher, $voucher->uses_period->firstDay($today))->where('reservations.member_id', $memberId)->count();
    }

    private function usedAtOutlet(Voucher $voucher, string $memberId, string $outletId, CarbonImmutable $today): int
    {
        return $this->used($voucher, $today)->where('pos_orders.outlet_id', $outletId)->count()
            + $this->holds($voucher)->where('reservations.outlet_id', $outletId)->where('reservations.member_id', '<>', $memberId)->count();
    }

    /**
     * The completed orders that used a copy of the Voucher, not a test copy, and kept it, from the business day on.
     *
     * @return Builder<Reservation>
     */
    private function used(Voucher $voucher, ?CarbonImmutable $from): Builder
    {
        return Reservation::query()
            ->join('member_vouchers', 'member_vouchers.id', '=', 'reservations.member_voucher_id')
            ->join('pos_orders', fn (JoinClause $join) => $join->on('pos_orders.tenant_id', '=', 'reservations.tenant_id')->on('pos_orders.pos_order_id', '=', 'reservations.pos_order_id'))
            ->where('member_vouchers.voucher_id', $voucher->id)
            ->where('member_vouchers.test', false)
            ->whereIn('reservations.kind', [ReservationKind::Voucher, ReservationKind::CashVoucher])
            ->where('reservations.status', ReservationStatus::Confirmed)
            ->whereNull('reservations.returned_at')
            ->when($from !== null, fn (Builder $query) => $query->where('pos_orders.business_date', '>=', $from?->toDateString()));
    }

    /**
     * The open holds of copies of the Voucher, not test copies.
     *
     * @return Builder<Reservation>
     */
    private function holds(Voucher $voucher): Builder
    {
        return Reservation::query()->open()
            ->join('member_vouchers', 'member_vouchers.id', '=', 'reservations.member_voucher_id')
            ->where('member_vouchers.voucher_id', $voucher->id)
            ->where('member_vouchers.test', false)
            ->whereIn('reservations.kind', [ReservationKind::Voucher, ReservationKind::CashVoucher]);
    }
}
