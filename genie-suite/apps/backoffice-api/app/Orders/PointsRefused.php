<?php

declare(strict_types=1);

namespace App\Orders;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An order that asked for points as money off, refused: nothing is stored, and
 * the customer goes back to checkout with `message`. Answered as the customer
 * API's refusals are, `{ problem, message, …extra }`.
 */
final class PointsRefused extends RuntimeException
{
    /** @param  array<string, int>  $extra */
    private function __construct(
        public readonly int $status,
        public readonly string $problem,
        string $message,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    /** No valid Member Token of the business's Tenant, or the CDP has no such Member. */
    public static function signedOut(): self
    {
        return new self(401, 'signed_out', 'Please sign in again to use your points.');
    }

    /** The business is not on the CDP, or its Tenant's points are not spent here. */
    public static function off(): self
    {
        return new self(409, 'points_off', 'Points can\'t be used for money off here right now.');
    }

    /** The Member has fewer points than the order asked for. */
    public static function fewerPoints(int $available): self
    {
        return new self(409, 'points_changed', 'You have fewer points now. Check your order and try again.', ['points_available' => $available]);
    }

    /** The order no longer takes those points (its bill or the terms changed). */
    public static function changed(?int $maxPoints = null): self
    {
        return new self(409, 'points_changed', 'Your order changed. Check the points and try again.', $maxPoints === null ? [] : ['max_points' => $maxPoints]);
    }

    /** Until staff complete orders, nothing sees an order paid at the counter. */
    public static function notAtCounter(): self
    {
        return new self(409, 'points_not_at_counter', 'Points can\'t be used when paying at the counter yet.');
    }

    /** Until a payment gateway, nothing sees an order paid online. */
    public static function wholeOrderOnly(): self
    {
        return new self(409, 'points_whole_order_only', 'Points can only pay for a whole order for now.');
    }

    /** The CDP could not hold them (down, busy, or an answer not expected). */
    public static function unavailable(): self
    {
        return new self(503, 'points_unavailable', 'We couldn\'t use your points just now. Try again, or pay without points.');
    }

    /** A refusal, not an error: the CDP failing is logged where it is answered. */
    public function report(): void
    {
    }

    public function render(): JsonResponse
    {
        return response()->json(['problem' => $this->problem, 'message' => $this->getMessage()] + $this->extra, $this->status);
    }
}
