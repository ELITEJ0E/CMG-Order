<?php

namespace App\Reports;

use App\Domain\Drawer\DrawerStatus;
use App\Domain\Drawer\MovementKind;
use App\Domain\Kitchen\KitchenStatus;
use App\Domain\Order\OrderStatus;
use App\Domain\Report\EndOfDay;
use App\Http\Api\Timestamp;
use App\Models\ClockEntry;
use App\Models\DrawerMovement;
use App\Models\DrawerSession;
use App\Models\Order;

/**
 * The end-of-day checks of an outlet's business day (App\Domain\Report\EndOfDay), from what every counter has sent:
 * the day's orders still open or held, the rounds of its orders still in the kitchen, its drawer sessions not counted,
 * its clock entries not ended, and its cash pickups.
 */
final class EndOfDayChecks
{
    /** @return list<array<string, mixed>> */
    public function of(string $outletId, string $businessDate): array
    {
        $orders = Order::query()
            ->where(['outlet_id' => $outletId, 'business_date' => $businessDate])
            ->whereIn('status', [OrderStatus::Open, OrderStatus::Held])
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get(['id', 'display_number', 'status', 'total'])
            ->map(fn (Order $order) => [
                'order_id' => $order->id,
                'display_number' => $order->display_number,
                'status' => $order->status->value,
                'total' => $order->total,
            ])
            ->all();

        // Each round not collected of the day's orders still in the kitchen, in the order sent.
        $inKitchen = Order::query()
            ->where(['outlet_id' => $outletId, 'business_date' => $businessDate, 'in_kitchen' => true])
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get(['id', 'display_number', 'document'])
            ->flatMap(fn (Order $order) => collect($order->document['rounds'])
                ->reject(fn (array $round) => $round['status'] === KitchenStatus::Collected->value)
                ->map(fn (array $round) => [
                    'order_id' => $order->id,
                    'display_number' => $order->display_number,
                    'round_id' => $round['id'],
                    'status' => $round['status'],
                ]))
            ->values()
            ->all();

        $drawers = DrawerSession::query()
            ->where(['outlet_id' => $outletId, 'business_date' => $businessDate, 'status' => DrawerStatus::Open])
            ->with('counter:id,number,name')
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get(['id', 'counter_id', 'expected'])
            ->map(fn (DrawerSession $drawer) => [
                'drawer_session_id' => $drawer->id,
                'counter' => ['id' => $drawer->counter->id, 'number' => $drawer->counter->number, 'name' => $drawer->counter->name],
                'expected' => $drawer->expected,
            ])
            ->all();

        $clockedIn = ClockEntry::query()
            ->where(['outlet_id' => $outletId, 'business_date' => $businessDate])
            ->whereNull('clocked_out_at')
            ->with('staff:id,short_name')
            ->orderBy('clocked_in_at')
            ->orderBy('id')
            ->get(['id', 'staff_id', 'clocked_in_at'])
            ->map(fn (ClockEntry $entry) => [
                'clock_entry_id' => $entry->id,
                'staff_id' => $entry->staff_id,
                'name' => $entry->staff->short_name,
                'clocked_in_at' => Timestamp::format($entry->clocked_in_at),
            ])
            ->all();

        $pickups = DrawerMovement::query()
            ->join('drawer_sessions', 'drawer_sessions.id', '=', 'drawer_movements.drawer_session_id')
            ->where(['drawer_sessions.outlet_id' => $outletId, 'drawer_sessions.business_date' => $businessDate])
            ->where('drawer_movements.kind', MovementKind::CashPickup)
            ->pluck('drawer_movements.amount')
            ->map(fn (mixed $amount) => (int) $amount)
            ->all();

        return EndOfDay::checks($orders, $inKitchen, $drawers, $clockedIn, $pickups);
    }
}
