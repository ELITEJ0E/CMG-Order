<?php

declare(strict_types=1);

namespace App\Cdp;

use App\Models\PointsHold;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Gives back points Genie's CDP holds on orders (`points_holds`), the release
 * outbox: a `releasing` hold is sent DELETE /points/reservations/{id} until the
 * CDP answers, after the Backoff, and never past `held_until`, when the CDP has
 * freed the points by itself. `cdp:release-points` runs it every minute
 * (routes/console.php); App\Orders\OrderPoints marks holds `releasing` and makes
 * the first try, and cancelled() does for the orders the portal cancels.
 */
final class PointsReleases
{
    /** Holds read at a time. */
    private const CHUNK = 100;

    public function __construct(private readonly PointsReservations $reservations)
    {
    }

    /**
     * Expires the lapsed holds, then tries each `releasing` hold that is due.
     *
     * @return array{released: int, expired: int, spent: int, releasing: int}
     */
    public function due(): array
    {
        $counts = ['released' => 0, 'expired' => $this->sweep(), 'spent' => 0, 'releasing' => 0];

        PointsHold::query()
            ->where('status', PointsHoldStatus::Releasing)
            ->where('next_attempt_at', '<=', CarbonImmutable::now())
            ->chunkById(self::CHUNK, function (Collection $holds) use (&$counts): void {
                foreach ($holds as $hold) {
                    $counts[$this->release($hold)->value]++;
                }
            });

        return $counts;
    }

    /**
     * The `held` holds of orders staff cancelled in the portal, which never calls
     * the API: each becomes `releasing` (`release_reason` cancelled) and due now,
     * so due() sends its DELETE in the same run. As OrderPoints::release() does
     * for an order the API stops; one past `held_until` is left to sweep().
     *
     * @return int how many holds
     */
    public function cancelled(): int
    {
        $now = CarbonImmutable::now();

        return PointsHold::query()
            ->where('status', PointsHoldStatus::Held)
            ->where('held_until', '>', $now)
            ->whereHas('order', fn ($order) => $order->where('status', OrderStatus::Cancelled))
            ->update(['status' => PointsHoldStatus::Releasing, 'release_reason' => 'cancelled', 'next_attempt_at' => $now]);
    }

    /**
     * `held` holds past `held_until` whose order is not paid (or was never
     * stored) become `expired`, with no call: the CDP freed them at that moment.
     * A payment after this still spends them (OrderPoints::spend), and the CDP
     * confirms them late.
     *
     * @return int how many expired
     */
    public function sweep(): int
    {
        return PointsHold::query()
            ->where('status', PointsHoldStatus::Held)
            ->where('held_until', '<=', CarbonImmutable::now())
            ->whereDoesntHave('order', fn ($order) => $order->whereNotNull('paid_at'))
            ->update(['status' => PointsHoldStatus::Expired, 'next_attempt_at' => null]);
    }

    /**
     * One try at giving back a `releasing` hold:
     *
     *   past held_until                        → expired, no call (the CDP freed them)
     *   200 (released, or freed already), 404  → released
     *   409 reservation_spent                   → spent (an event spent it: logged as an error)
     *   anything else                           → still releasing, due again after the Backoff
     *
     * Never over a hold that changed meanwhile (the order paid: spent); one that
     * is not `releasing` is left as it is, with no call.
     */
    public function release(PointsHold $hold): PointsHoldStatus
    {
        if ($hold->status !== PointsHoldStatus::Releasing) {
            return $hold->status;
        }

        $now = CarbonImmutable::now();
        $releasing = PointsHold::query()->whereKey($hold->id)->where('status', PointsHoldStatus::Releasing);

        if ($hold->held_until->lessThanOrEqualTo($now)) {
            $releasing->update(['status' => PointsHoldStatus::Expired, 'next_attempt_at' => null]);

            return PointsHoldStatus::Expired;
        }

        $response = $this->send($hold);
        $attempts = $hold->attempts + 1;
        $status = $response?->status();

        if ($status === 200 || $status === 404) {
            $releasing->update([
                'status' => PointsHoldStatus::Released,
                'attempts' => $attempts,
                'last_error' => null,
                'next_attempt_at' => null,
                'released_at' => $now,
            ]);

            return PointsHoldStatus::Released;
        }

        $error = ['status' => $status, 'code' => $response?->json('code')];
        if ($status === 409 && $error['code'] === 'reservation_spent') {
            $releasing->update(['status' => PointsHoldStatus::Spent, 'attempts' => $attempts, 'last_error' => json_encode($error), 'next_attempt_at' => null]);
            logger()->error('The CDP had spent points being released', ['reservation_id' => $hold->reservation_id, 'order_id' => $hold->order_uuid]);

            return PointsHoldStatus::Spent;
        }

        $releasing->update([
            'attempts' => $attempts,
            'last_error' => json_encode($error),
            'next_attempt_at' => Backoff::after($attempts, $now),
        ]);
        logger()->warning('The CDP did not release points; they will be released again', [
            'reservation_id' => $hold->reservation_id,
            'order_id' => $hold->order_uuid,
            'attempts' => $attempts,
        ] + $error);

        return PointsHoldStatus::Releasing;
    }

    /** The DELETE; null when the CDP can't be reached, or the call throws (reported). */
    private function send(PointsHold $hold): ?Response
    {
        try {
            return $this->reservations->release($hold->tenant_id, $hold->reservation_id);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
