<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Genie\Shared\Enums\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * Staff cancel a placed order the customer never paid: it won't be made. The CDP
 * never heard of it, so no event. Points held on it go back to the Member: the
 * API's `cdp:release-points` releases a cancelled order's `held` holds within a
 * minute (App\Cdp\PointsReleases::cancelled() there).
 */
final class CancelOrder
{
    /** @throws OrderChanged the order is no longer placed; nothing was written */
    public function handle(Order $order, User $by, string $reason): Order
    {
        return DB::transaction(function () use ($order, $by, $reason): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->canCancel()) {
                throw OrderChanged::now($order);
            }

            $order->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => CarbonImmutable::now(),
                'closed_by' => $by->id,
                'close_reason' => $reason,
            ])->save();

            return $order;
        });
    }
}
