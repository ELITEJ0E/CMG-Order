<?php

declare(strict_types=1);

namespace App\Orders;

use Carbon\CarbonImmutable;
use Genie\Shared\Enums\PaymentChannel;

/**
 * How a mini program order gets paid, and so when it may take points: the rules
 * the payment gateway and staff completing orders (slice C) change, kept here so
 * C changes only this class.
 *
 * Until C, nothing records a payment but the dummy payment page
 * (`orders.dummy_payment`, staging and demos): an order paid online counts as
 * paid only with it on; one paid at the counter is never recorded as paid; an
 * order with nothing to pay is paid. A points order is only taken when it will be
 * seen paid (the CDP spends points only on a completed order), so:
 *  - points never go with pay at the counter;
 *  - without the dummy payment (production), points only when they pay it all.
 */
final class PaymentRules
{
    /**
     * Whether the order is paid as it is placed, so it is completed for the CDP at
     * once (contract §3.2: an order earns only once paid).
     */
    public function paidOnPlacement(?PaymentChannel $channel, int $total): bool
    {
        if ($total === 0) {
            return true;
        }

        return $channel !== null && $channel->isOnline() && (bool) config('orders.dummy_payment');
    }

    /** Whether something sees an order paid online. C: the business has a gateway. */
    public function settlesOnline(): bool
    {
        return (bool) config('orders.dummy_payment');
    }

    /** Whether something sees an order paid at the counter. C: staff complete orders. */
    public function settlesAtCounter(): bool
    {
        return false;
    }

    /** The least an online payment takes, in sen (the gateway's minimum). */
    public function minOnlinePayment(): int
    {
        return max(1, (int) config('orders.min_online_payment'));
    }

    /**
     * Whether an order may take points with this channel, leaving this total to
     * pay: nothing left, or the channel's payment is seen.
     */
    public function takesPoints(?PaymentChannel $channel, int $totalAfterPoints): bool
    {
        if ($totalAfterPoints === 0) {
            return true;
        }
        if ($channel === null) {
            return false;
        }

        return $channel->isOnline() ? $this->settlesOnline() : $this->settlesAtCounter();
    }

    /**
     * Whether points may leave this total to pay on some channel: nothing; or, while
     * orders settle online, at least the online minimum; else what the counter
     * settles. The points offer (OrderPoints::offer) asks this.
     */
    public function settles(int $total): bool
    {
        if ($total === 0) {
            return true;
        }
        if ($this->settlesOnline()) {
            return $total >= $this->minOnlinePayment();
        }

        return $this->settlesAtCounter();
    }

    /**
     * Until when the CDP holds an order's points: now + `orders.points_hold_minutes`,
     * at most the CDP's 72 hours. C: per channel (a gateway's settling time, a
     * counter Pickup).
     */
    public function holdUntil(?PaymentChannel $channel): CarbonImmutable
    {
        $minutes = min(72 * 60, max(1, (int) config('orders.points_hold_minutes')));

        return CarbonImmutable::now()->addMinutes($minutes);
    }
}
