<?php

declare(strict_types=1);

namespace App\Orders;

use App\Cdp\CdpClient;
use App\Cdp\OrderEvents;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\OrderStatus;

/**
 * The one way an order becomes paid: placed paid already (nothing to pay, or the
 * dummy payment), and later a payment gateway's callback or staff taking the
 * money at the counter (slice C). On a business on the CDP, its points holds are
 * spent (OrderPoints::spend) and its OrderCompleted recorded listing them
 * (OrderEvents::completed), so the Member spends the points and earns on what
 * they paid.
 *
 * Call it in the transaction that takes the payment, with the order locked (or
 * just created): the order, its holds and its event change together. An order
 * paid already is left as it is; one that is no longer `placed` (cancelled in
 * the portal) is refused with OrderNotPayable, before anything changes.
 */
final class MarkOrderPaid
{
    public function __construct(
        private readonly CdpClient $cdp,
        private readonly OrderPoints $points,
        private readonly OrderEvents $events,
    ) {
    }

    /** @throws OrderNotPayable the order is not `placed` (cancelled) */
    public function handle(Order $order, ?CarbonImmutable $paidAt = null): void
    {
        if ($order->paid_at !== null) {
            return;
        }
        if ($order->status !== OrderStatus::Placed) {
            throw new OrderNotPayable($order->uuid, $order->status);
        }

        $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => $paidAt ?? CarbonImmutable::now()])->save();

        $tenant = $this->cdp->tenantFor($order->business);
        if ($tenant === null) {
            return;
        }

        $this->points->spend($order);
        $this->events->completed($order, $tenant);
    }
}
