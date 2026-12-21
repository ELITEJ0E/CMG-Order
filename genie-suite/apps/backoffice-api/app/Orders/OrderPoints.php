<?php

declare(strict_types=1);

namespace App\Orders;

use App\Cdp\Backoff;
use App\Cdp\PointsHoldStatus;
use App\Cdp\PointsReleases;
use App\Cdp\PointsReservations;
use App\Cdp\PointsToCashTerms;
use App\Models\Business;
use App\Models\Order;
use App\Models\PointsHold;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\PaymentChannel;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Points as money off on a mini program order (the CDP contract, §3.2): what an
 * order may take (offer), the CDP holding them as it is placed (hold), and the
 * hold's life after (`points_holds`, App\Cdp\PointsHoldStatus):
 *
 *  - kept with the stored order, `held` (keep), and `spent` once the order is
 *    paid (spend, from MarkOrderPaid), so its OrderCompleted lists it;
 *  - released (DELETE) when the order is not stored (abandon), or, unpaid, fails
 *    or is cancelled (release): tried once right after the commit, then by
 *    `cdp:release-points` (App\Cdp\PointsReleases) until the CDP answers or
 *    `held_until` passes;
 *  - expired once `held_until` passes on an unpaid order (PointsReleases::sweep).
 */
final class OrderPoints
{
    /** No offer: the order has nothing to pay. */
    public const NOTHING_TO_PAY = 'nothing_to_pay';

    /** No offer: the Member has fewer points than the least that may be spent. */
    public const NOT_ENOUGH_POINTS = 'not_enough_points';

    /** No offer: the order is too small for the least that may be spent, or leaves too little to pay online. */
    public const ORDER_TOO_SMALL = 'order_too_small';

    /** No offer: until something sees a payment made, points only when they pay the whole order. */
    public const WHOLE_ORDER_ONLY = 'whole_order_only';

    public function __construct(
        private readonly OrderPricer $pricer,
        private readonly PaymentRules $rules,
        private readonly PointsReservations $reservations,
        private readonly PointsReleases $releases,
    ) {
    }

    /**
     * The most points the order takes, and its bill with them, or why none.
     *
     *  1. The most whole units the Member's points and the order allow: the
     *     discount is at most the subtotal and `max_share` % of it.
     *  2. Fewer than `min_units`: no offer.
     *  3. The bill must leave what some channel settles (PaymentRules::settles():
     *     nothing, or at least the online minimum); else a unit fewer, down to
     *     `min_units`.
     *
     * `counter` is whether the order may then be paid at the counter.
     *
     * @return array{offer: array{points: int, discount: int, counter: bool, totals: array{subtotal: int, points_discount: int, service_charge: int, tax: int, total: int}, charges: list<array{label: string, rate: float, amount: int}>}|null, reason: string|null}
     */
    public function offer(PointsToCashTerms $terms, int $available, Store $store, int $subtotal): array
    {
        if ($subtotal <= 0) {
            return ['offer' => null, 'reason' => self::NOTHING_TO_PAY];
        }

        $cap = min($subtotal, intdiv($subtotal * $terms->maxShare, 100));
        $affordable = intdiv(max(0, $available), $terms->pointsPerUnit);
        $units = min($affordable, intdiv($cap, $terms->unitValue));
        if ($units < $terms->minUnits) {
            return ['offer' => null, 'reason' => $affordable < $terms->minUnits ? self::NOT_ENOUGH_POINTS : self::ORDER_TOO_SMALL];
        }

        for (; $units >= $terms->minUnits; $units--) {
            $bill = $this->pricer->bill($store, $subtotal, $units * $terms->unitValue);
            if ($this->rules->settles($bill['total'])) {
                $charges = $bill['charges'];
                unset($bill['charges']);

                return ['offer' => [
                    'points' => $units * $terms->pointsPerUnit,
                    'discount' => $bill['points_discount'],
                    'counter' => $this->rules->takesPoints(PaymentChannel::PayAtCounter, $bill['total']),
                    'totals' => $bill,
                    'charges' => $charges,
                ], 'reason' => null];
            }
        }

        $payable = $this->rules->settlesOnline() || $this->rules->settlesAtCounter();

        return ['offer' => null, 'reason' => $payable ? self::ORDER_TOO_SMALL : self::WHOLE_ORDER_ONLY];
    }

    /**
     * Asks the CDP to hold the Member's points on the order, as money off its
     * `$amountDue` (the subtotal). Nothing is stored here: the caller keeps the
     * hold with the order, or abandons it.
     *
     * Not answered (no answer in time, or the CDP failing), it is asked once more
     * with the same Idempotency-Key and body. The CDP may have held the points
     * before the answer was lost: it then answers that hold again, so the order
     * keeps it, where a hold nobody knows of would lock the points until it lapses.
     * (The CDP keeps no answer of its own failure, so that retry holds afresh.)
     *
     * @throws PointsRefused the CDP's refusal, as the customer sees it
     */
    public function hold(string $tenant, string $memberId, string $orderUuid, string $outletId, int $amountDue, int $points, CarbonImmutable $until): HeldPoints
    {
        $body = [
            'member_id' => $memberId,
            'order_id' => $orderUuid,
            'outlet_id' => $outletId,
            'amount_due' => $amountDue,
            'points' => $points,
            'hold_until' => $until->toIso8601ZuluString(),
        ];
        $key = (string) Str::uuid();
        $response = $this->reservations->hold($tenant, $body, $key);
        if ($response === null || $response->serverError()) {
            $response = $this->reservations->hold($tenant, $body, $key);
        }

        if ($response?->status() === 201) {
            $reservationId = $response->json('reservation_id');
            $held = $response->json('points');
            $discount = $response->json('discount');
            if (is_string($reservationId) && $reservationId !== '' && is_int($held) && $held > 0 && is_int($discount) && $discount >= 0 && $discount <= $amountDue) {
                return new HeldPoints($tenant, $memberId, $orderUuid, $reservationId, $held, $discount, $amountDue, $this->heldUntil($response, $until));
            }

            // Held, but not as asked: it lapses at hold_until.
            logger()->error('The CDP held points with an answer that can\'t be read', ['order_id' => $orderUuid, 'reservation_id' => $reservationId]);

            throw PointsRefused::unavailable();
        }

        throw $this->refusal($response, $orderUuid);
    }

    /** Keeps the hold with its order, just stored: `held` until the order is paid. Call it in that transaction. */
    public function keep(Order $order, HeldPoints $held): PointsHold
    {
        return PointsHold::query()->create($this->row($held) + [
            'business_id' => $order->business_id,
            'order_id' => $order->id,
            'status' => PointsHoldStatus::Held,
        ]);
    }

    /**
     * Gives back points held for an order that was not stored (`$reason`:
     * refused after the hold, lost a race, or failed): a `releasing` row with no
     * order, and one try at once. A hold that an order kept after all (the race's
     * winner) is that order's, and left alone. Never throws: it runs on the way
     * out of a failure, whose error is the one to answer.
     */
    public function abandon(Business $business, HeldPoints $held, string $reason): void
    {
        try {
            $hold = PointsHold::query()->firstOrCreate(['reservation_id' => $held->reservationId], $this->row($held) + [
                'business_id' => $business->id,
                'order_id' => null,
                'status' => PointsHoldStatus::Releasing,
                'release_reason' => $reason,
                // Due for cdp:release-points should the first try never happen (the process dies).
                'next_attempt_at' => Backoff::after(1, CarbonImmutable::now()),
            ]);
            if (! $hold->wasRecentlyCreated) {
                return;
            }

            $this->releaseAfterCommit($hold);
        } catch (Throwable $e) {
            // Nothing recorded (the database failing too): still give the points back, once.
            report($e);
            try {
                $this->reservations->release($held->tenant, $held->reservationId);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Gives back the points held for an unpaid order (`$reason`: C's payment
     * failing, E's cancel): its `held` holds become `releasing`, each tried once
     * after the commit. Spent points are left alone (a paid order gives its points
     * back by OrderVoided/OrderRefunded), so it is safe on any order.
     */
    public function release(Order $order, string $reason): void
    {
        foreach ($order->pointsHolds()->where('status', PointsHoldStatus::Held)->get() as $hold) {
            $changed = PointsHold::query()->whereKey($hold->id)->where('status', PointsHoldStatus::Held)->update([
                'status' => PointsHoldStatus::Releasing,
                'release_reason' => $reason,
                'next_attempt_at' => Backoff::after(1, CarbonImmutable::now()),
            ]);
            if ($changed === 1) {
                $this->releaseAfterCommit($hold);
            }
        }
    }

    /**
     * The order is paid: its holds are `spent`, whatever their state, so its
     * OrderCompleted lists them (the CDP confirms a released or expired one late).
     * Call it in the transaction that makes the order paid (MarkOrderPaid).
     */
    public function spend(Order $order): void
    {
        PointsHold::query()->where('order_id', $order->id)->where('status', '!=', PointsHoldStatus::Spent)->update([
            'status' => PointsHoldStatus::Spent,
            'next_attempt_at' => null,
        ]);
    }

    /**
     * The reservations the order's OrderCompleted lists: its spent holds.
     *
     * @return list<string>
     */
    public function reservationIds(Order $order): array
    {
        return $order->pointsHolds()->where('status', PointsHoldStatus::Spent)->pluck('reservation_id')->values()->all();
    }

    /**
     * The CDP's refusal to hold, as the customer sees it. One the customer can't
     * act on (busy, down, a bug) is logged with the CDP's code.
     */
    private function refusal(?Response $response, string $orderUuid): PointsRefused
    {
        $code = $response?->json('code');
        $refusal = match ($code) {
            'member_not_found' => PointsRefused::signedOut(),
            'loyalty_not_enabled', 'points_to_cash_off', 'points_to_cash_not_here' => PointsRefused::off(),
            'insufficient_points' => PointsRefused::fewerPoints(max(0, (int) $response->json('points_available'))),
            'discount_exceeds_share', 'discount_exceeds_amount_due', 'points_below_minimum', 'points_not_whole_units' => PointsRefused::changed(
                is_int($max = $response->json('max_points')) ? $max : null,
            ),
            default => null,
        };
        if ($refusal !== null) {
            return $refusal;
        }

        logger()->warning('The CDP did not hold points for an order', [
            'order_id' => $orderUuid,
            'status' => $response?->status(),
            'problem' => is_string($code) ? $code : null,
        ]);

        return PointsRefused::unavailable();
    }

    /** Tries the release once the transaction commits (at once outside one); a failure there is only reported. */
    private function releaseAfterCommit(PointsHold $hold): void
    {
        DB::afterCommit(function () use ($hold): void {
            try {
                $this->releases->release($hold->refresh());
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** When the CDP frees the points by itself: as it answered, else as asked. */
    private function heldUntil(Response $response, CarbonImmutable $asked): CarbonImmutable
    {
        $answered = $response->json('held_until');
        try {
            return is_string($answered) ? CarbonImmutable::parse($answered) : $asked;
        } catch (Throwable) {
            return $asked;
        }
    }

    /** @return array<string, mixed> */
    private function row(HeldPoints $held): array
    {
        return [
            'order_uuid' => $held->orderUuid,
            'tenant_id' => $held->tenant,
            'member_id' => $held->memberId,
            'reservation_id' => $held->reservationId,
            'points' => $held->points,
            'discount' => $held->discount,
            'amount_due' => $held->amountDue,
            'held_until' => $held->heldUntil,
        ];
    }
}
