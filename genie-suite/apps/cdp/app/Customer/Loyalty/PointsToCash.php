<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Http\Api\ApiProblem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Points-to-cash (slice 13b, ADR-029, ADR-031): a Member spends points as a cash discount on a mini program order, at
 * the programme's rate, when the Tenant turned it on (D6). The order and its bill are the Mini Program Backend's, so
 * the CDP takes the amount due as it is given, and holds the points against the order's ID. The Member signed in with
 * a code (ADR-030), so a spend needs none of its own.
 *
 * 1. The points the Member chooses are held as a reservation on the order, for HOLD_HOURS or until the time asked. A
 *    new amount replaces the one held.
 * 2. The order's `OrderCompleted` spends them (ApplyPosEvent). If it does not come in time, the hold lapses, and the
 *    points are free again; a completion that lists them later still spends them.
 */
final class PointsToCash
{
    public const HOLD_HOURS = 2;

    /** How far ahead a hold may be asked to last: a Pickup paid at the counter up to two days ahead. */
    public const MAX_HOLD_HOURS = 72;

    public function __construct(private readonly ReservePoints $reserve) {}

    /**
     * Holds the points on the order, in place of any held there already. When the new amount cannot be held, those
     * stay held.
     *
     * @param  int  $amountDue  in sen, the order's bill before tax, as the Mini Program Backend gives it
     *
     * @throws ApiProblem
     */
    public function hold(LoyaltyChannel $channel, string $memberId, string $orderId, string $outletId, int $amountDue, int $points, ?CarbonInterface $until = null): Reservation
    {
        $member = Member::query()->find($memberId) ?? throw new ApiProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.');

        return CustomerDatabase::transaction(function () use ($channel, $member, $orderId, $outletId, $amountDue, $points, $until): Reservation {
            self::ensureOffered($channel);
            Reservation::ensureOrderOpen($orderId);

            // The Member's points are locked before the reservations, as when points are reserved or spent.
            MemberPoints::lockFor($member->id);
            Reservation::query()->where('kind', ReservationKind::Points)->where('pos_order_id', $orderId)->where('status', ReservationStatus::Held)
                ->update(['status' => ReservationStatus::Released, 'released_at' => now()]);

            return $this->reserve->handle($member, $points, $orderId, $outletId, $amountDue, $until ?? CarbonImmutable::now()->addHours(self::HOLD_HOURS));
        });
    }

    /**
     * Lets the points go: they are free again. Safe to repeat.
     *
     * @throws ApiProblem when there is no such hold, or its order spent the points
     */
    public function release(string $reservationId): Reservation
    {
        return CustomerDatabase::transaction(function () use ($reservationId): Reservation {
            $reservation = (Str::isUuid($reservationId) ? Reservation::query()->where('kind', ReservationKind::Points)->lockForUpdate()->find($reservationId) : null)
                ?? throw new ApiProblem(404, 'reservation_not_found', 'The Tenant has no such points reservation.');

            if ($reservation->status === ReservationStatus::Confirmed) {
                throw new ApiProblem(409, 'reservation_spent', 'Its order was completed, and the points were spent.');
            }

            if ($reservation->status === ReservationStatus::Held) {
                $reservation->forceFill(['status' => ReservationStatus::Released, 'released_at' => now()])->save();
            }

            return $reservation;
        });
    }

    /**
     * @throws ApiProblem when the Tenant does not offer points-to-cash, or not on the channel's orders (HITL 37)
     */
    private static function ensureOffered(LoyaltyChannel $channel): void
    {
        $programme = ProgrammeVersion::current();

        if (! $programme->enabled) {
            throw new ApiProblem(409, 'loyalty_not_enabled', 'The Tenant\'s loyalty programme is off.');
        }

        if (! $programme->points_to_cash) {
            throw new ApiProblem(409, 'points_to_cash_off', 'The Tenant does not let Members spend points as cash.');
        }

        if (! $programme->spendsIn($channel)) {
            throw new ApiProblem(409, 'points_to_cash_not_here', 'The Tenant does not let Members spend points as cash on this backend\'s orders.');
        }
    }
}
