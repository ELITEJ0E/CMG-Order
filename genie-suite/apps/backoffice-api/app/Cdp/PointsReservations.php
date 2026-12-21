<?php

declare(strict_types=1);

namespace App\Cdp;

use Illuminate\Http\Client\Response;

/**
 * Genie CDP's points reservations (the mini program contract, §3.2): points held
 * on an order as money off, until its OrderCompleted spends them or they are
 * released. Answers as CdpClient does: the CDP's response, or null when it
 * can't be reached. App\Orders\OrderPoints decides what each answer means.
 */
final class PointsReservations
{
    public function __construct(private readonly CdpClient $cdp)
    {
    }

    /**
     * POST /points/reservations: holds a Member's points on an order, in place of
     * what the order held. A new hold has a new $idempotencyKey; asked again with
     * the same key and body, the CDP answers the hold it took.
     *
     * @param  array{member_id: string, order_id: string, outlet_id: string, amount_due: int, points: int, hold_until: string}  $body
     */
    public function hold(string $tenant, array $body, string $idempotencyKey): ?Response
    {
        return $this->cdp->post($tenant, 'points/reservations', $body, idempotencyKey: $idempotencyKey);
    }

    /** DELETE /points/reservations/{id}: gives the points back. Safe to repeat. */
    public function release(string $tenant, string $reservationId): ?Response
    {
        return $this->cdp->delete($tenant, 'points/reservations/'.rawurlencode($reservationId));
    }
}
