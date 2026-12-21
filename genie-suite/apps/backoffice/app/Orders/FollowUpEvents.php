<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\CdpEvent;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Closure;
use Genie\Shared\Enums\CdpEventStatus;

/**
 * Records an order's follow-up event for Genie's CDP (OrderVoided, or an
 * OrderRefunded per refund) in `cdp_events`, the API's outbox: `pending` and
 * due now. The API's `cdp:deliver` sends it within a minute, once the CDP has
 * the order's OrderCompleted. The portal never calls the API or the CDP.
 *
 * The event goes to the Tenant the completion went to, whatever the business is
 * linked to now. An order with no OrderCompleted was never reported (its
 * business was not on the CDP when it was paid): nothing is recorded.
 *
 * Call it in the transaction that changes the order, with the order locked.
 */
final class FollowUpEvents
{
    /**
     * @param  Closure(string $tenant): array<string, mixed>  $event  the whole event, for the completion's Tenant (Genie\Shared\Cdp\PosEvents)
     * @return CdpEvent|null null when the order was never reported
     */
    public function record(Order $order, Closure $event): ?CdpEvent
    {
        $completion = $order->cdpEvents()->where('event_type', CdpEvent::COMPLETED)->first();
        if ($completion === null) {
            return null;
        }

        $payload = $event($completion->tenant_id);

        return CdpEvent::query()->forceCreate([
            'event_id' => $payload['event_id'],
            'order_id' => $order->id,
            'tenant_id' => $completion->tenant_id,
            'event_type' => $payload['event_type'],
            'payload' => $payload,
            'status' => CdpEventStatus::Pending,
            'attempts' => 0,
            'next_attempt_at' => CarbonImmutable::now(),
        ]);
    }
}
