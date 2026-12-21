<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Reservations\Reservation;
use App\Customer\Reservations\ReservationKind;
use App\Customer\Reservations\ReservationStatus;
use App\Http\Api\ApiProblem;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Holds a Member's points for an order as a cash discount: points-to-cash on a mini program order (slice 13b,
 * ADR-029). Points are spent in whole units of the programme's rate, at least its minimum, and the discount cannot
 * exceed the amount due (slice 6, D5), nor the share of it the programme lets points pay (HITL 37). They are spent when the order's `OrderCompleted` confirms the reservation,
 * and are free again if it is released or expires. An order has one points reservation in use at a
 * time (R5).
 */
final class ReservePoints
{
    public function __construct(private readonly PointsLedger $ledger) {}

    /**
     * @param  int  $amountDue  in sen, before the discount
     *
     * @throws ApiProblem when the points cannot be held
     */
    public function handle(Member $member, int $points, string $posOrderId, string $outletId, int $amountDue, CarbonInterface $expiresAt): Reservation
    {
        $discount = $this->discount(ProgrammeVersion::current(), $points, $amountDue);

        try {
            return CustomerDatabase::transaction(function () use ($member, $points, $posOrderId, $outletId, $discount, $expiresAt): Reservation {
                $account = MemberPoints::lockFor($member->id);
                $forOrder = Reservation::query()->where('kind', ReservationKind::Points)->where('pos_order_id', $posOrderId);

                // A held reservation past its expiry, not yet swept, no longer holds anything.
                (clone $forOrder)->where('status', ReservationStatus::Held)->where('expires_at', '<=', now())->update(['status' => ReservationStatus::Expired]);

                if ((clone $forOrder)->whereIn('status', [ReservationStatus::Held, ReservationStatus::Confirmed])->exists()) {
                    throw self::alreadyReserved();
                }

                $this->ensureAvailable($points, $this->ledger->available($account));

                return Reservation::query()->create([
                    'kind' => ReservationKind::Points,
                    'member_id' => $member->id,
                    'pos_order_id' => $posOrderId,
                    'outlet_id' => $outletId,
                    'points' => $points,
                    'discount' => $discount,
                    'currency' => 'MYR',
                    'status' => ReservationStatus::Held,
                    'expires_at' => $expiresAt,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Another reservation was made for the order at the same moment.
            throw self::alreadyReserved();
        }
    }

    /**
     * @throws ApiProblem when the programme does not allow the spend
     */
    private function discount(ProgrammeVersion $programme, int $points, int $amountDue): int
    {
        if (! $programme->enabled) {
            throw new ApiProblem(409, 'loyalty_not_enabled', 'The Tenant\'s loyalty programme is off.');
        }

        if ($points % $programme->redemption_points !== 0) {
            throw new ApiProblem(422, 'points_not_whole_units', "Points are spent in whole units of {$programme->redemption_points}.");
        }

        if (intdiv($points, $programme->redemption_points) < $programme->minimum_units) {
            throw new ApiProblem(422, 'points_below_minimum', 'At least '.($programme->minimum_units * $programme->redemption_points).' points are spent at a time.');
        }

        $discount = $programme->discountFor($points);

        if ($discount > $amountDue) {
            throw new ApiProblem(422, 'discount_exceeds_amount_due', 'The discount would be more than the amount due.');
        }

        if ($discount > $programme->maxDiscount($amountDue)) {
            $most = $programme->maxDiscount($amountDue);

            throw new ApiProblem(422, 'discount_exceeds_share', "Points pay at most {$programme->spend_max_share}% of the amount due: a discount of {$most} sen.", [
                'max_share' => $programme->spend_max_share,
                'max_discount' => $most,
                // The most points that buy a discount within it: whole units, as they are spent.
                'max_points' => intdiv($most, $programme->redemption_unit) * $programme->redemption_points,
            ]);
        }

        return $discount;
    }

    /**
     * @throws ApiProblem when the Member cannot spend that many
     */
    private function ensureAvailable(int $points, int $available): void
    {
        if ($points > $available) {
            throw new ApiProblem(409, 'insufficient_points', "The Member can spend {$available} points now.", ['points_available' => $available]);
        }
    }

    private static function alreadyReserved(): ApiProblem
    {
        return new ApiProblem(409, 'points_already_reserved', 'The order already has a points reservation. Release it to reserve another amount.');
    }
}
