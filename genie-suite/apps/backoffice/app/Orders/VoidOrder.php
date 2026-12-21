<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Staff void a paid order that shouldn't count: a mistake, a duplicate, not
 * served. When it was reported, its OrderVoided is recorded for the CDP in the
 * same transaction (FollowUpEvents): the order stops counting as a visit, its
 * Member loses what it earned and gets back every point it spent. Genie moves
 * no money: staff give it back themselves.
 */
final class VoidOrder
{
    public function __construct(private readonly FollowUpEvents $events)
    {
    }

    /** @throws OrderChanged the order is no longer voidable; nothing was written */
    public function handle(Order $order, User $by, string $reason): Order
    {
        try {
            return DB::transaction(function () use ($order, $by, $reason): Order {
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $order->canVoid()) {
                    throw OrderChanged::now($order);
                }

                $now = CarbonImmutable::now()->startOfSecond();
                $order->forceFill([
                    'status' => OrderStatus::Voided,
                    'voided_at' => $now,
                    'closed_by' => $by->id,
                    'close_reason' => $reason,
                ])->save();
                $this->events->record($order, fn (string $tenant) => PosEvents::voided($tenant, $order->uuid, PosEvents::VOID_VERSION, $now));

                return $order;
            });
        } catch (UniqueConstraintViolationException) {
            // Its OrderVoided is recorded already (the event ID is the order's): voided before.
            throw new OrderChanged(OrderStatus::Voided);
        }
    }
}
