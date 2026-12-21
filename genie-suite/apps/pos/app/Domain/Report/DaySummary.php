<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Money\Money;
use App\Domain\Order\BillTotals;
use App\Domain\Order\OrderStatus;
use App\Domain\Payment\Tender;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;

/**
 * A business day's figures from its records (B7): the end of day's summary, the summary report by counter (the
 * prototype's g03) and the body of each Z-report. A pure function of what it is given, so the same records always give
 * the same document (resources/contracts/reports/summary.schema.json, held by the cases in
 * resources/contracts/reports/cases): the caller chooses the records (a whole day; one counter's; a Z-report's range).
 *
 * - `sales` adds up the bills of the orders sold (completed, and refunded since in part or whole), as the device sold
 *   them: a sale stands on the day it was made. `orders` counts them, the cancelled and the voided ones, and the
 *   orders with a sale refund among the refunds.
 * - `refunds` adds up the refunds made on the day (B8), each on its own day whatever the sale's: what they paid back
 *   (amount and cash rounding), the sale refunds' figures, and by the tender each part went back by.
 * - `payments` and `tenders` add up the payments: what each collected (amount and cash rounding), online and offline.
 * - `drawers` lists each session with its expected cash; a counted one with its count and variance. `cash` adds them
 *   up: expected over every session, counted and variance over the counted ones, and how many are not counted.
 * - `flagged_orders` lists the orders with flags, each with its flags' codes once, for review.
 *
 * Orders and payments are in the order given; drawers by counter number, then ID; flagged orders by ID (UUIDv7, so the
 * order they were opened in).
 */
final class DaySummary
{
    /**
     * @param  list<ReportOrder>  $orders  the orders closed (completed, cancelled or voided) on the day
     * @param  list<ReportPayment>  $payments  the payments taken on the day
     * @param  list<ReportRefund>  $refunds  the refunds made on the day
     * @param  list<ReportDrawer>  $drawers  the day's drawer sessions
     * @return array<string, mixed>
     */
    public static function of(string $businessDate, ?ReportCounter $counter, array $orders, array $payments, array $refunds, array $drawers): array
    {
        $sold = [OrderStatus::Completed, OrderStatus::PartiallyRefunded, OrderStatus::Refunded];
        $completed = array_values(array_filter($orders, fn (ReportOrder $order) => in_array($order->status, $sold, true)));
        $figure = fn (string $field): int => array_sum(array_map(fn (ReportOrder $order) => $order->bill->toArray()[$field], $completed));
        $saleRefunds = array_values(array_filter($refunds, fn (ReportRefund $refund) => $refund->kind === RefundKind::Sale));
        $refunded = fn (string $field): int => array_sum(array_map(fn (ReportRefund $refund) => $refund->bill?->toArray()[$field] ?? 0, $saleRefunds));
        $parts = array_merge(...array_map(fn (ReportRefund $refund) => $refund->parts, $refunds));

        usort($drawers, fn (ReportDrawer $a, ReportDrawer $b) => [$a->counter->number, $a->id] <=> [$b->counter->number, $b->id]);
        $counted = array_values(array_filter($drawers, fn (ReportDrawer $drawer) => $drawer->counted !== null));

        $flagged = array_values(array_filter($orders, fn (ReportOrder $order) => $order->flags !== []));
        usort($flagged, fn (ReportOrder $a, ReportOrder $b) => $a->id <=> $b->id);

        return [
            'business_date' => $businessDate,
            'counter' => $counter?->toArray(),
            'sales' => array_combine(BillTotals::FIELDS, array_map($figure, BillTotals::FIELDS)),
            'orders' => [
                'completed' => count($completed),
                'cancelled' => count(array_filter($orders, fn (ReportOrder $order) => $order->status === OrderStatus::Cancelled)),
                'voided' => count(array_filter($orders, fn (ReportOrder $order) => $order->status === OrderStatus::Voided)),
                'refunded' => count(array_unique(array_map(fn (ReportRefund $refund) => $refund->orderId, $saleRefunds))),
            ],
            'payments' => [
                'count' => count($payments),
                'amount' => Money::sum(array_map(fn (ReportPayment $payment) => $payment->amount, $payments))->sen,
                'rounding' => Money::sum(array_map(fn (ReportPayment $payment) => $payment->rounding, $payments))->sen,
                'collected' => self::collected($payments)->sen,
            ],
            'tenders' => array_map(function (Tender $tender) use ($payments): array {
                $of = array_values(array_filter($payments, fn (ReportPayment $payment) => $payment->tender === $tender));

                return [
                    'tender' => $tender->value,
                    'count' => count($of),
                    'collected' => self::collected($of)->sen,
                    'online' => self::collected(array_filter($of, fn (ReportPayment $payment) => ! $payment->offline))->sen,
                    'offline' => self::collected(array_filter($of, fn (ReportPayment $payment) => $payment->offline))->sen,
                ];
            }, Tender::cases()),
            'refunds' => [
                'count' => count($refunds),
                'amount' => Money::sum(array_map(fn (RefundPart $part) => $part->amount, $parts))->sen,
                'rounding' => Money::sum(array_map(fn (RefundPart $part) => $part->rounding, $parts))->sen,
                'total' => RefundPart::paidBackBy($parts)->sen,
                'sales' => array_combine(BillTotals::FIELDS, array_map($refunded, BillTotals::FIELDS)),
                'tenders' => array_map(function (Tender $tender) use ($parts): array {
                    $of = array_values(array_filter($parts, fn (RefundPart $part) => $part->tender === $tender));

                    return ['tender' => $tender->value, 'count' => count($of), 'refunded' => RefundPart::paidBackBy($of)->sen];
                }, Tender::cases()),
            ],
            'drawers' => array_map(fn (ReportDrawer $drawer) => [
                'drawer_session_id' => $drawer->id,
                'counter' => $drawer->counter->toArray(),
                'status' => $drawer->status->value,
                'opening_float' => $drawer->openingFloat->sen,
                'floats_added' => $drawer->floatsAdded->sen,
                'cash_sales' => $drawer->cashSales->sen,
                'cash_refunds' => $drawer->cashRefunds->sen,
                'pickups' => $drawer->pickups->sen,
                'expected' => $drawer->expected()->sen,
                'counted' => $drawer->counted?->sen,
                'variance' => $drawer->variance()?->sen,
                'variance_reason' => $drawer->varianceReason,
            ], $drawers),
            'cash' => [
                'expected' => Money::sum(array_map(fn (ReportDrawer $drawer) => $drawer->expected(), $drawers))->sen,
                'counted' => Money::sum(array_map(fn (ReportDrawer $drawer) => $drawer->counted, $counted))->sen,
                'variance' => Money::sum(array_map(fn (ReportDrawer $drawer) => $drawer->variance(), $counted))->sen,
                'uncounted' => count($drawers) - count($counted),
            ],
            'flagged_orders' => array_map(fn (ReportOrder $order) => [
                'order_id' => $order->id,
                'display_number' => $order->displayNumber,
                'status' => $order->status->value,
                'flags' => array_values(array_unique($order->flags)),
            ], $flagged),
        ];
    }

    /** @param  iterable<ReportPayment>  $payments */
    private static function collected(iterable $payments): Money
    {
        $collected = [];
        foreach ($payments as $payment) {
            $collected[] = $payment->amount->add($payment->rounding);
        }

        return Money::sum($collected);
    }
}
