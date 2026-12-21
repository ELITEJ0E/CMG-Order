<?php

declare(strict_types=1);

namespace App\Orders;

use Carbon\CarbonImmutable;

/**
 * Points Genie's CDP has just held on an order (OrderPoints::hold()), before the
 * order is stored: what its `points_holds` row is made from. Money in sen.
 */
final readonly class HeldPoints
{
    public function __construct(
        public string $tenant,
        public string $memberId,
        public string $orderUuid,
        public string $reservationId,
        public int $points,
        public int $discount,
        public int $amountDue,
        public CarbonImmutable $heldUntil,
    ) {
    }
}
