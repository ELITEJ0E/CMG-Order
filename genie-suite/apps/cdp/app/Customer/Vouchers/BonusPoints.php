<?php

namespace App\Customer\Vouchers;

use App\Customer\Loyalty\LoyaltyChannel;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderLine;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;

/**
 * Bonus points Vouchers (HITL 27): the extra points an order earns its Member for the bonus points Vouchers it used.
 * The CDP works them out alone, when it settles the order (PointsLedger::settleOrder), so the app and the till do
 * nothing new: the app holds the Voucher as any other, and the order's `OrderCompleted` lists it.
 *
 * - The bonus is flat: the programme's base rate times the multiplier less one, never times the Member's tier (×2
 *   points is one more base point per RM1, for a Gold Member as for a Bronze one), so a Voucher costs the same for
 *   every Member, and staff read its cost from its multiplier alone.
 * - It is on what the order earns on (collected less refunds, and less cash vouchers unless they earn), or on the share
 *   of that the lines for its menu items are of every line, so a refund or a void takes it back with the rest.
 * - It goes into the order's earned points, as one figure: refunds and voids follow it as they follow the rest. It
 *   does not count toward tiers, as qualifying points are worked out from spend at the base rate (MemberTiers).
 * - Only an order that earns points has it: a hold is refused while loyalty is off, or does not earn in the app.
 */
final class BonusPoints
{
    /**
     * Why a bonus points Voucher cannot be used on an app order now, or null when it can.
     */
    public static function notApplicable(Voucher $voucher): ?NotApplicable
    {
        if (! $voucher->isBonusPoints()) {
            return null;
        }

        $programme = ProgrammeVersion::current();

        return $programme->enabled && $programme->earnsIn(LoyaltyChannel::App) ? null : NotApplicable::NoPointsEarned;
    }

    /**
     * The extra points the order earns its Member for the bonus points Vouchers used on it.
     *
     * @param  int  $earnable  in sen, what the order earns on (PosOrder::earnable)
     */
    public static function extra(PosOrder $order, string $memberId, ProgrammeVersion $programme, int $earnable): int
    {
        if ($earnable <= 0) {
            return 0;
        }

        $vouchers = Reservation::query()
            ->join('member_vouchers', 'member_vouchers.id', '=', 'reservations.member_voucher_id')
            ->join('vouchers', 'vouchers.id', '=', 'member_vouchers.voucher_id')
            ->where('reservations.pos_order_id', $order->pos_order_id)
            ->where('reservations.member_id', $memberId)
            ->where('reservations.kind', ReservationKind::Voucher)
            ->where('reservations.status', ReservationStatus::Confirmed)
            ->where('vouchers.kind', VoucherKind::BonusPoints)
            ->get(['vouchers.points_multiplier', 'vouchers.menu_item_ids']);

        if ($vouchers->isEmpty()) {
            return 0;
        }

        $lines = PosOrderLine::query()->where('pos_order_id', $order->pos_order_id)->get(['item_id', 'net']);
        $allNet = (int) $lines->sum('net');

        return (int) $vouchers->sum(function (Reservation $voucher) use ($lines, $allNet, $earnable, $programme): int {
            /** @var list<string>|null $itemIds */
            $itemIds = json_decode((string) $voucher->getAttribute('menu_item_ids'), true);
            $on = $itemIds === null ? $earnable : self::shareOf($lines->whereIn('item_id', $itemIds)->sum('net'), $allNet, $earnable);
            // The base rate in hundredths times the multiplier less one, in basis points: millionths, as earnRate().
            $rate = $programme->baseRate() * ((int) $voucher->getAttribute('points_multiplier') - 100) * 100;

            return PointsLedger::points($on, $rate);
        });
    }

    /**
     * The items' share of what the order earns on: their lines' net of every line's, rounded down.
     */
    private static function shareOf(int $itemsNet, int $allNet, int $earnable): int
    {
        return $itemsNet <= 0 || $allNet <= 0 ? 0 : intdiv($earnable * min($itemsNet, $allNet), $allNet);
    }
}
