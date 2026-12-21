<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\ConsumerClient;
use App\Customer\Loyalty\LoyaltyChannel;
use App\Customer\Loyalty\PointsToCash;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

/**
 * Points-to-cash (slice 13b, ADR-029, ADR-031): a signed-in Member spends points as a cash discount on a mini program
 * order. The points are held on the order, and its `OrderCompleted` spends them.
 */
#[Group('Points-to-cash', 'A signed-in Member spends points as a cash discount on a mini program order. The points are held on the order, and its `OrderCompleted` spends them.', weight: 4)]
final class PointsController
{
    /**
     * Hold points on an order
     *
     * Holds the points a signed-in Member chose on the order, in place of any held there already, and answers the
     * discount they buy. The CDP checks the spend against the programme (whether it lets points be spent on this
     * backend's orders, and the share of the `amount_due` they may pay), the `amount_due` and the points the Member can
     * spend; it takes the `amount_due` as given, as the bill is the backend's. Take the `discount` off the
     * bill before tax, and list the `reservation_id` on the order's `OrderCompleted`, which spends them. If the order
     * is not completed in time, the hold lapses and the points are free again; a completion that lists it later still
     * spends them. When a new amount cannot be held, the points held stay as they were.
     */
    #[Response(201, 'The points are held.', type: PointsReservationResource::class)]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    #[RespondsWithProblem(409, 'order_completed', 'The order was reported completed already.')]
    #[RespondsWithProblem(409, 'loyalty_not_enabled', 'The Tenant\'s loyalty programme is off.')]
    #[RespondsWithProblem(409, 'points_to_cash_off', 'The Tenant does not let Members spend points as cash.')]
    #[RespondsWithProblem(409, 'points_to_cash_not_here', 'The Tenant lets Members spend points as cash, but not on this backend\'s orders: the mini program\'s or the app\'s.')]
    #[RespondsWithProblem(409, 'insufficient_points', 'The Member cannot spend this many points now. `points_available` says how many they can.')]
    #[RespondsWithProblem(409, 'points_already_reserved', 'Another hold on the order was made at the same moment: try again.')]
    #[RespondsWithProblem(422, 'points_not_whole_units', 'The points are not a whole number of `points_per_unit`.')]
    #[RespondsWithProblem(422, 'points_below_minimum', 'The points are fewer than `min_units`.')]
    #[RespondsWithProblem(422, 'discount_exceeds_amount_due', 'The discount would be more than the `amount_due`.')]
    #[RespondsWithProblem(422, 'discount_exceeds_share', 'The discount would be more than the share of the `amount_due` the Tenant lets points pay. `max_share` is that share in percent, `max_discount` the most discount in sen, and `max_points` the most points that buy it.')]
    public function hold(HoldPointsRequest $request, PointsToCash $pointsToCash): JsonResponse
    {
        $reservation = $pointsToCash->hold(
            LoyaltyChannel::ofClient(ConsumerClient::of($request)),
            $request->string('member_id')->toString(),
            $request->string('order_id')->lower()->toString(),
            $request->string('outlet_id')->toString(),
            $request->integer('amount_due'),
            $request->integer('points'),
            $request->holdUntil(),
        );

        return (new PointsReservationResource($reservation))->response()->setStatusCode(201);
    }

    /**
     * Release points
     *
     * The points held are free again: take their discount off the order's bill. Safe to repeat.
     *
     * @param  string  $reservation  The `reservation_id`.
     */
    #[RespondsWithProblem(404, 'reservation_not_found', 'The Tenant has no such points reservation.')]
    #[RespondsWithProblem(409, 'reservation_spent', 'Its order was completed, and the points were spent.')]
    public function release(string $reservation, PointsToCash $pointsToCash): PointsReservationResource
    {
        return new PointsReservationResource($pointsToCash->release($reservation));
    }
}
