<?php

declare(strict_types=1);

namespace App\Cdp;

use App\Models\CdpEvent;
use App\Models\Order;
use App\Orders\OrderPoints;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\CdpEventStatus;
use Genie\Shared\Enums\PaymentChannel;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The events an order owes Genie's CDP (the POS contract's §4 envelope, the
 * mini program contract's §3.4), recorded in `cdp_events` in the transaction
 * that changes the order, and sent once it commits (EventDelivery); what the
 * CDP doesn't take then, `php artisan cdp:deliver` sends again.
 *
 * Whatever makes an order paid (App\Orders\MarkOrderPaid: placing an order paid
 * already; later a payment gateway's callback, or staff taking the money at the
 * counter) records its OrderCompleted here, in the same transaction.
 */
final class OrderEvents
{
    private const COMPLETED = PosEvents::COMPLETED;

    public function __construct(
        private readonly CdpClient $cdp,
        private readonly EventDelivery $delivery,
        private readonly OrderPoints $points,
    ) {
    }

    /**
     * Records the paid order's OrderCompleted for the Tenant, so its Member earns
     * points on it, and sends it once the transaction commits. Call it in the
     * transaction that makes the order paid. Recording it again changes nothing:
     * the event ID is derived from the order ID.
     */
    public function completed(Order $order, string $tenant): CdpEvent
    {
        $payload = $this->completedEvent($order, $tenant);
        $event = CdpEvent::query()->firstOrCreate(['event_id' => $payload['event_id']], [
            'order_id' => $order->id,
            'tenant_id' => $tenant,
            'event_type' => self::COMPLETED,
            'payload' => $payload,
            'status' => CdpEventStatus::Pending,
            'attempts' => 0,
            // Due for cdp:deliver should the first try never happen (the process dies).
            'next_attempt_at' => Backoff::after(1, CarbonImmutable::now()),
        ]);

        if ($event->wasRecentlyCreated) {
            DB::afterCommit(function () use ($event): void {
                // The order is placed whatever happens here: cdp:deliver tries again.
                try {
                    $this->delivery->send(collect([$event]));
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }

        return $event;
    }

    /** Whether the CDP has the order's OrderCompleted (accepted, or a duplicate of it). */
    public function completedSent(Order $order): bool
    {
        return $order->cdpEvents()->where('event_type', self::COMPLETED)->where('status', CdpEventStatus::Sent)->exists();
    }

    /**
     * The order's OrderCompleted. `totals.gross` is the subtotal and `collected`
     * what the customer paid after points as money off, which they earn on; the
     * schema has no points total (`gross` − `collected` with the charges carries
     * it). `reservations` lists the points holds it spends (MarkOrderPaid spends
     * them first), left out when none.
     *
     * @return array<string, mixed>
     */
    private function completedEvent(Order $order, string $tenant): array
    {
        $paidAt = $order->paid_at;
        $lines = [];
        foreach ($order->lines->values() as $i => $line) {
            $lines[] = [
                'line_id' => (string) ($i + 1),
                'item_id' => (string) $line->menu_item_id,
                'qty' => $line->qty,
                'unit_price' => $line->unit_price,
                'net' => $line->net,
            ];
        }
        // What the customer paid: what they earn on.
        $payment = $order->total > 0 ? $this->payment($order->payment_channel, $order->total) : null;
        $reservations = $this->points->reservationIds($order);

        return [
            'event_id' => PosEvents::completedId($order->uuid),
            'event_type' => self::COMPLETED,
            'event_version' => 1,
            'tenant_id' => $tenant,
            'occurred_at' => $paidAt->toIso8601String(),
            'producer' => PosEvents::PRODUCER,
            'data' => [
                'pos_order_id' => $order->uuid,
                'order_version' => 1,
                'outlet_id' => $this->cdp->outletFor($order->business, $order->store->store_id),
                'business_date' => $paidAt->setTimezone('Asia/Kuala_Lumpur')->toDateString(),
                'completed_at' => $paidAt->toIso8601String(),
                'captured_offline' => false,
                'channel' => 'mini_program',
                'order_type' => match ($order->service_type) {
                    'dine_in', 'eat_in' => 'dine_in',
                    'delivery' => 'delivery',
                    default => 'pickup',
                },
                'member' => $order->member_id === null ? null : ['member_id' => $order->member_id],
                'lines' => $lines,
                'totals' => [
                    'gross' => $order->subtotal,
                    'service_charge' => $order->service_charge,
                    'tax' => $order->tax,
                    'collected' => $order->total,
                    'currency' => 'MYR',
                ],
                'payments' => $payment === null ? [] : [$payment],
            ] + ($reservations === [] ? [] : ['reservations' => $reservations]),
        ];
    }

    /** @return array{method: string, provider: string, amount: int}|null */
    private function payment(?string $channel, int $amount): ?array
    {
        $channel = PaymentChannel::tryFrom((string) $channel);
        if ($channel === null) {
            return null;
        }

        return [
            'method' => match ($channel) {
                PaymentChannel::Card, PaymentChannel::ApplePay, PaymentChannel::GooglePay => 'card',
                PaymentChannel::DuitNowQr => 'duitnow',
                PaymentChannel::TouchNGo, PaymentChannel::GrabPay, PaymentChannel::Boost, PaymentChannel::ShopeePay => 'ewallet',
                default => 'other',
            },
            'provider' => $channel->label(),
            'amount' => $amount,
        ];
    }
}
