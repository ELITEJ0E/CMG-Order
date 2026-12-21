<?php

namespace App\Reports;

use App\Domain\Drawer\DrawerDocument;
use App\Domain\Drawer\DrawerStatus;
use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Order\OrderStatus;
use App\Domain\Payment\Tender;
use App\Domain\Refund\RefundPart;
use App\Domain\Report\DaySummary;
use App\Domain\Report\ReportCounter;
use App\Domain\Report\ReportDrawer;
use App\Domain\Report\ReportOrder;
use App\Domain\Report\ReportPayment;
use App\Domain\Report\ReportRefund;
use App\Models\Counter;
use App\Models\DrawerSession;
use App\Models\Order;
use App\Models\OrderFlag;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Database\Eloquent\Builder;

/**
 * A business day's records as App\Domain\Report\DaySummary reads them, from the database: the orders closed on the
 * day, the payments taken and the refunds made on it, and its drawer sessions. Narrowed to one counter (the summary report by counter), or
 * to a Z-report's range of the outlet's change feed: then only the records that became final within it, so a drawer
 * still open is in none until it is counted.
 */
final class DayRecords
{
    /**
     * The day's summary.
     *
     * @param  array{0: int, 1: int}|null  $range  the changes after the first number, through the second
     * @return array<string, mixed>
     */
    public function summary(string $outletId, string $businessDate, ?Counter $counter = null, ?array $range = null): array
    {
        return DaySummary::of(
            $businessDate,
            $counter === null ? null : new ReportCounter($counter->id, $counter->number, $counter->name),
            $this->orders($outletId, $businessDate, $counter?->id, $range),
            $this->payments($outletId, $businessDate, $counter?->id, $range),
            $this->refunds($outletId, $businessDate, $counter?->id, $range),
            $this->drawers($outletId, $businessDate, $counter?->id, $range),
        );
    }

    /**
     * Whether the outlet has records of the day that became final within the range.
     *
     * @param  array{0: int, 1: int}  $range
     */
    public function any(string $outletId, string $businessDate, array $range): bool
    {
        return $this->orderQuery($outletId, $businessDate, null, $range)->exists()
            || $this->paymentQuery($outletId, $businessDate, null, $range)->exists()
            || $this->refundQuery($outletId, $businessDate, null, $range)->exists()
            || $this->drawerQuery($outletId, $businessDate, null, $range)->exists();
    }

    /**
     * @param  array{0: int, 1: int}|null  $range
     * @return list<ReportOrder>
     */
    private function orders(string $outletId, string $businessDate, ?string $counterId, ?array $range): array
    {
        $orders = $this->orderQuery($outletId, $businessDate, $counterId, $range)
            ->orderBy('closed_at')
            ->orderBy('id')
            ->get(['id', 'display_number', 'counter_id', 'status', 'gross', 'discount', 'net', 'service_charge', 'tax', 'total', 'flagged']);

        $flags = OrderFlag::query()
            ->whereIn('order_id', $orders->where('flagged', true)->pluck('id'))
            ->orderBy('id')
            ->get(['order_id', 'code'])
            ->groupBy('order_id');

        return $orders->map(fn (Order $order) => new ReportOrder(
            $order->id,
            $order->display_number,
            $order->counter_id,
            $order->status,
            new BillTotals(
                Money::sen($order->gross),
                Money::sen($order->discount),
                Money::sen($order->net),
                Money::sen($order->service_charge),
                Money::sen($order->tax),
                Money::sen($order->total),
            ),
            ($flags[$order->id] ?? collect())->map(fn (OrderFlag $flag) => $flag->code->value)->values()->all(),
        ))->all();
    }

    /**
     * @param  array{0: int, 1: int}|null  $range
     * @return list<ReportPayment>
     */
    private function payments(string $outletId, string $businessDate, ?string $counterId, ?array $range): array
    {
        return $this->paymentQuery($outletId, $businessDate, $counterId, $range)
            ->orderBy('payments.taken_at')
            ->get(['payments.tender', 'payments.amount', 'payments.rounding', 'payments.offline', 'payments.counter_id'])
            ->map(fn (Payment $payment) => new ReportPayment(
                $payment->tender,
                Money::sen($payment->amount),
                Money::sen($payment->rounding),
                $payment->offline,
                $payment->counter_id,
            ))
            ->all();
    }

    /**
     * @param  array{0: int, 1: int}|null  $range
     * @return list<ReportRefund>
     */
    private function refunds(string $outletId, string $businessDate, ?string $counterId, ?array $range): array
    {
        return $this->refundQuery($outletId, $businessDate, $counterId, $range)
            ->orderBy('refunded_at')
            ->orderBy('id')
            ->get(['order_id', 'kind', 'gross', 'discount', 'net', 'service_charge', 'tax', 'total', 'payments', 'counter_id'])
            ->map(fn (Refund $refund) => new ReportRefund(
                $refund->order_id,
                $refund->kind,
                $refund->total === null ? null : new BillTotals(
                    Money::sen($refund->gross),
                    Money::sen($refund->discount),
                    Money::sen($refund->net),
                    Money::sen($refund->service_charge),
                    Money::sen($refund->tax),
                    Money::sen($refund->total),
                ),
                array_map(fn (array $part) => new RefundPart(
                    $part['payment_id'],
                    Tender::from($part['tender']),
                    Money::sen($part['amount']),
                    Money::sen($part['rounding']),
                ), $refund->payments),
                $refund->counter_id,
            ))
            ->all();
    }

    /**
     * @param  array{0: int, 1: int}|null  $range
     * @return list<ReportDrawer>
     */
    private function drawers(string $outletId, string $businessDate, ?string $counterId, ?array $range): array
    {
        return $this->drawerQuery($outletId, $businessDate, $counterId, $range)
            ->with('counter:id,number,name')
            ->get(['id', 'counter_id', 'document'])
            ->map(fn (DrawerSession $drawer) => ReportDrawer::of(
                DrawerDocument::fromArray($drawer->document),
                new ReportCounter($drawer->counter->id, $drawer->counter->number, $drawer->counter->name),
            ))
            ->all();
    }

    /**
     * Orders closed on the day: completed (refunded since or not), cancelled or voided. A refund leaves its order in
     * the range it closed in (`closed_change`): the refund is counted on its own day.
     *
     * @param  array{0: int, 1: int}|null  $range
     * @return Builder<Order>
     */
    private function orderQuery(string $outletId, string $businessDate, ?string $counterId, ?array $range): Builder
    {
        return Order::query()
            ->where(['outlet_id' => $outletId, 'closed_business_date' => $businessDate])
            ->whereNotIn('status', [OrderStatus::Open, OrderStatus::Held])
            ->when($counterId !== null, fn (Builder $query) => $query->where('counter_id', $counterId))
            ->when($range !== null, fn (Builder $query) => $query->where('closed_change', '>', $range[0])->where('closed_change', '<=', $range[1]));
    }

    /**
     * Payments taken on the day, at the outlet (through their orders): at the counter that took them.
     *
     * @param  array{0: int, 1: int}|null  $range
     * @return Builder<Payment>
     */
    private function paymentQuery(string $outletId, string $businessDate, ?string $counterId, ?array $range): Builder
    {
        return Payment::query()
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.outlet_id', $outletId)
            ->where('payments.business_date', $businessDate)
            ->when($counterId !== null, fn (Builder $query) => $query->where('payments.counter_id', $counterId))
            ->when($range !== null, fn (Builder $query) => $query->where('payments.change_number', '>', $range[0])->where('payments.change_number', '<=', $range[1]));
    }

    /**
     * Refunds made on the day, at the outlet: at the counter that made them.
     *
     * @param  array{0: int, 1: int}|null  $range
     * @return Builder<Refund>
     */
    private function refundQuery(string $outletId, string $businessDate, ?string $counterId, ?array $range): Builder
    {
        return Refund::query()
            ->where(['outlet_id' => $outletId, 'business_date' => $businessDate])
            ->when($counterId !== null, fn (Builder $query) => $query->where('counter_id', $counterId))
            ->when($range !== null, fn (Builder $query) => $query->where('change_number', '>', $range[0])->where('change_number', '<=', $range[1]));
    }

    /**
     * The day's drawer sessions; within a range, the ones counted in it.
     *
     * @param  array{0: int, 1: int}|null  $range
     * @return Builder<DrawerSession>
     */
    private function drawerQuery(string $outletId, string $businessDate, ?string $counterId, ?array $range): Builder
    {
        return DrawerSession::query()
            ->where(['outlet_id' => $outletId, 'business_date' => $businessDate])
            ->when($counterId !== null, fn (Builder $query) => $query->where('counter_id', $counterId))
            ->when($range !== null, fn (Builder $query) => $query
                ->where('status', DrawerStatus::Counted)
                ->where('counted_change', '>', $range[0])
                ->where('counted_change', '<=', $range[1]));
    }
}
