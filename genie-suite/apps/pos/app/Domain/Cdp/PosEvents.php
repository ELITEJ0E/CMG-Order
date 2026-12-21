<?php

declare(strict_types=1);

namespace App\Domain\Cdp;

use App\Domain\Bill\BillCalculator;
use App\Domain\Bill\Charges;
use App\Domain\Money\Money;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDiscount;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderLine;
use App\Domain\Order\OrderStatus;
use App\Domain\Payment\Payment;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;
use App\Domain\Sync\Flag;
use App\Domain\Sync\FlagCode;
use LogicException;

/**
 * An order as the CDP's v1 events tell it (B11; the CDP's contract §4, `apps/cdp/resources/contracts/genie-pos-cdp/
 * events`): the `data` of an `OrderCompleted` or an `OrderRefunded`.
 *
 * - The totals are the device's bill (ADR-050: the device's figures stand; they are on the receipt); each line's
 *   `promotion_discount` and `net` are the server's working of the lines with the outlet's charges, as the device
 *   sends none per line. On an order flagged `bill_differs` the lines may not add up to the totals.
 * - A **sale payment** is one not taken after another device completed the order (`payment_after_completion`). What
 *   it **holds** is what changed hands (amount and rounding) less what was paid back of it at the checkout or as an
 *   overpayment (`payment` refunds, amount and rounding). `collected` is what the sale payments hold, at most the
 *   bill's total and their rounding: rounding is in `collected`, as the contract has no `totals.rounding`. A
 *   payment's `provider` is the tender option's name as sold ("Visa"), not its code: the contract's "who carried the
 *   payment" (B4b).
 * - The member is the CDP's ID, or for a capture `{"capture": "<command_id>"}`, which App\Cdp\DeliverCdpEvents
 *   replaces with the capture's phone and consent when it sends the event: the data never holds personal data.
 */
final class PosEvents
{
    /** @return array<string, mixed> */
    public static function orderCompleted(Order $order, Charges $charges): array
    {
        if ($order->closedBusinessDate === null || $order->closedAt === null || ! $order->status->isSold()) {
            throw new LogicException("Order {$order->id} is not sold: it has no OrderCompleted.");
        }

        // The order's data with the member after `order_type`, where the CDP's events have always had it.
        $data = [];
        foreach (self::order($order, $charges) as $key => $value) {
            $data[$key] = $value;
            if ($key === 'order_type') {
                $data['member'] = match (true) {
                    $order->member === null => null,
                    $order->member->captured => ['capture' => $order->member->commandId],
                    default => ['member_id' => $order->member->memberId],
                };
            }
        }

        return $data;
    }

    /**
     * An order closed with a business date, sold or voided, as the CDP's `OrderCompleted` tells it but without the
     * member: the one mapping of a sale, which the data pipeline's documents (App\Domain\Pipeline\PipelineDocuments)
     * take too. `completed_at` is when it closed. A voided order is unpaid: no payments, `collected` 0.
     *
     * @return array<string, mixed>
     */
    public static function order(Order $order, Charges $charges): array
    {
        if ($order->closedBusinessDate === null || $order->closedAt === null || ! ($order->status->isSold() || $order->status === OrderStatus::Voided)) {
            throw new LogicException("Order {$order->id} is neither sold nor voided.");
        }

        $bill = (new BillCalculator($charges))->calculate(
            $order->type,
            array_map(fn (OrderLine $line) => $line->toLine(), $order->lines),
            array_map(fn (OrderDiscount $discount) => $discount->toDiscount(), $order->discounts),
        );

        $lines = [];
        foreach ($order->lines as $line) {
            $figures = $bill->line($line->id);
            if (! $line->status->isCharged() || $figures === null) {
                continue;
            }
            $lines[] = [
                'line_id' => $line->id,
                'item_id' => $line->itemId,
                'category_id' => $line->categoryId,
                'qty' => $line->quantity,
                'unit_price' => $line->unitPrice()->sen,
                'promotion_discount' => $figures->discount->sen,
                'net' => $figures->net->sen,
            ];
        }

        $sales = self::salePayments($order);
        $held = Money::sum(array_map(fn (Payment $payment) => self::held($order, $payment), $sales));
        $rounding = Money::sum(array_map(
            fn (Payment $payment) => $payment->rounding->subtract(Money::sum(array_map(fn (RefundPart $part) => $part->rounding, self::paidBackParts($order, $payment)))),
            $sales,
        ));

        return [
            'pos_order_id' => $order->id,
            'order_version' => $order->revision,
            'outlet_id' => $order->outletId,
            'business_date' => $order->closedBusinessDate,
            'completed_at' => OrderDocument::time($order->closedAt),
            'captured_offline' => $order->member?->captured === true,
            'channel' => 'pos',
            'order_type' => $order->type->value,
            'lines' => $lines,
            'totals' => [
                'gross' => $order->bill->gross->sen,
                'promotion_discount' => $order->bill->discount->sen,
                'service_charge' => $order->bill->serviceCharge->sen,
                'tax' => $order->bill->tax->sen,
                'collected' => $held->min($order->bill->total->add($rounding))->max(Money::zero())->sen,
                'currency' => 'MYR',
            ],
            'payments' => array_values(array_map(fn (Payment $payment) => [
                'method' => $payment->tender->value,
                'provider' => $payment->providerName,
                'amount' => self::held($order, $payment)->sen,
            ], array_filter($sales, fn (Payment $payment) => self::held($order, $payment)->isPositive()))),
        ];
    }

    /**
     * A refund of the order's lines (a `sale` refund): what it paid back, shared over its lines by their price.
     *
     * @return array<string, mixed>
     */
    public static function orderRefunded(Order $order, Refund $refund): array
    {
        if ($refund->kind !== RefundKind::Sale) {
            throw new LogicException("Refund {$refund->id} pays back a payment: it is in OrderCompleted's payments, not an OrderRefunded.");
        }

        $total = $refund->paidBack();
        $weights = [];
        foreach ($refund->lines as $refunded) {
            $line = $order->line($refunded->lineId) ?? throw new LogicException("Order {$order->id} has no line {$refunded->lineId}.");
            $weights[$refunded->lineId] = $line->unitPrice()->sen * $refund->quantityOf($refunded->lineId);
        }
        $amounts = $weights === [] || array_sum($weights) === 0 ? array_map(fn () => Money::zero(), $weights) : $total->allocate($weights);

        $lines = [];
        foreach ($amounts as $lineId => $amount) {
            $lines[] = ['line_id' => (string) $lineId, 'qty' => $refund->quantityOf((string) $lineId), 'amount' => $amount->sen];
        }

        return [
            'pos_order_id' => $order->id,
            'order_version' => $order->revision,
            'lines' => $lines,
            'refund_total' => $total->sen,
        ];
    }

    /** @return list<Payment> the order's payments but those taken after another device completed it */
    private static function salePayments(Order $order): array
    {
        $late = array_map(
            fn (Flag $flag) => $flag->detail['payment_id'] ?? null,
            array_filter($order->flags, fn (Flag $flag) => $flag->code === FlagCode::PaymentAfterCompletion),
        );

        return array_values(array_filter($order->payments, fn (Payment $payment) => ! in_array($payment->id, $late, true)));
    }

    /** What the payment holds: what changed hands, less what `payment` refunds paid back of it (amount and rounding). */
    private static function held(Order $order, Payment $payment): Money
    {
        return $payment->collected()->subtract(Money::sum(array_map(fn (RefundPart $part) => $part->paidBack(), self::paidBackParts($order, $payment))));
    }

    /** @return list<RefundPart> the parts of `payment` refunds that paid back the payment */
    private static function paidBackParts(Order $order, Payment $payment): array
    {
        $parts = [];
        foreach ($order->refunds as $refund) {
            if ($refund->kind === RefundKind::Payment) {
                array_push($parts, ...array_filter($refund->parts, fn (RefundPart $part) => $part->paymentId === $payment->id));
            }
        }

        return $parts;
    }
}
