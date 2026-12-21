<?php

declare(strict_types=1);

namespace App\Domain\Receipt;

use App\Domain\Money\Money;
use App\Domain\Order\LineStatus;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDiscount;
use App\Domain\Order\OrderLine;
use App\Domain\Order\SoldOption;
use App\Domain\Order\SplitMode;
use App\Domain\Order\SplitPart;
use App\Domain\Order\SplitPartLine;
use App\Domain\Payment\Payment;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundedLine;
use App\Domain\Refund\RefundPart;
use DateTimeImmutable;
use LogicException;

/**
 * A receipt as data, not layout (`resources/contracts/receipts/`): what the printer, the email and the e-receipt page
 * each lay out their own way, the same for every one of them. A pure function of the order document and the outlet's
 * receipt context.
 *
 * Its figures are the order's: the bill the device showed (ADR-050: the device's figures stand), each line's item and
 * option prices as sold, each discount's name as sold and what it took, and each payment as taken (its `provider` is
 * the tender option's name as the till showed it, so a rename later changes no receipt). Voided lines are
 * left off. A payment's `amount` on the receipt is what it collected (its part of the bill and its cash rounding).
 * Refunds (B8) follow the payments, in the order made: each with the units it took back at their price as sold, and
 * what went back by each tender (its part and its cash rounding).
 *
 * A payment's receipt (B10: a split part's) is that payment's alone: its time and staff member, its `part` (which part
 * of the split, of how many, and its amount), its payment, its change, and the refunds against it, each with only its
 * part. An equal part or a payment by amount shows the whole order's lines and bill; a check by item shows its own
 * lines, each line's figure its share of the line's gross (with `share` when another check shares it too), and its
 * own bill. The order's own receipt has `part` null and every line's `share` null.
 *
 * `training` (B15) is true only on a practice order's receipt, which the tablet builds and prints (TRAINING, no
 * e-receipt); from the server it is always false, since practice orders stay on the tablet (B15r).
 */
final readonly class ReceiptDocument
{
    /**
     * The order's receipt, or with `$paymentId` that payment's.
     *
     * @return array<string, mixed>
     */
    public static function of(Order $order, ReceiptContext $context, ?string $paymentId = null): array
    {
        $payment = null;
        if ($paymentId !== null) {
            $payment = $order->payment($paymentId) ?? throw new LogicException("Order {$order->id} has no payment {$paymentId}.");
        }
        $at = $payment?->takenAt ?? $order->closedAt ?? $order->changedAt;
        $issuedAt = DateTimeImmutable::createFromInterface($at)->setTimezone($context->timezone);
        $lines = array_values(array_filter($order->lines, fn (OrderLine $line) => $line->status !== LineStatus::Voided));

        // A check by item has its own lines and bill; any other receipt the order's.
        $check = $payment?->partId === null || $order->split?->mode !== SplitMode::Item ? null : $order->split->part($payment->partId);
        $bill = $check?->bill ?? $order->bill;
        if ($check !== null) {
            $lines = array_values(array_filter($lines, fn (OrderLine $line) => $check->line($line->id) !== null));
        }
        $payments = $payment === null ? $order->payments : [$payment];
        $refunds = $payment === null ? $order->refunds : self::against($order->refunds, $payment->id);
        $token = $payment === null ? $order->receiptToken : $payment->receiptToken;

        return [
            'order_id' => $order->id,
            'order_number' => $order->displayNumber,
            'type' => $order->type->value,
            'status' => $order->status->value,
            // Always false on the server: practice orders stay on the tablet (B15r).
            'training' => $order->isTraining(),
            'issued_at' => $issuedAt->format('Y-m-d\TH:i:sP'),
            'merchant' => [
                'company_name' => $context->companyName,
                'sst_registration_no' => $context->sstRegistrationNo,
                'outlet_name' => $context->outletName,
            ],
            'header' => $context->header,
            'footer' => $context->footer,
            'counter' => $context->counterName,
            'cashier' => $context->staffName($payment?->staffId ?? $order->closedBy ?? $order->openedBy),
            'part' => $payment === null ? null : self::part($order, $payment),
            'lines' => array_map(fn (OrderLine $line) => [
                'name' => $line->name,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice()->sen,
                'amount' => $check?->line($line->id)?->gross->sen ?? $line->unitPrice()->multiply($line->quantity)->sen,
                'options' => array_map(fn (SoldOption $option) => [
                    'name' => $option->name,
                    'quantity' => $option->quantity,
                    'price' => $option->price->sen,
                ], $line->options),
                'note' => $line->note === '' ? null : $line->note,
                'takeaway' => $order->type->isTakeaway($line->toLine()),
                'share' => $check === null ? null : self::share($order, $check, $line->id),
            ], $lines),
            'subtotal' => $bill->gross->sen,
            // A check carries one discount figure, not one per discount.
            'discounts' => $check !== null ? [] : array_map(fn (OrderDiscount $discount) => [
                'name' => $discount->name,
                'amount' => $discount->taken->sen,
            ], array_values(array_filter($order->discounts, fn (OrderDiscount $discount) => ! $discount->taken->isZero()))),
            'discount' => $bill->discount->sen,
            'service_charge' => ['rate_bp' => $context->serviceChargeRate->basisPoints, 'amount' => $bill->serviceCharge->sen],
            'tax' => ['rate_bp' => $context->taxRate->basisPoints, 'amount' => $bill->tax->sen],
            'total' => $bill->total->sen,
            'rounding' => Money::sum(array_map(fn (Payment $payment) => $payment->rounding, $payments))->sen,
            'paid' => Money::sum(array_map(fn (Payment $payment) => $payment->collected(), $payments))->sen,
            'payments' => array_map(fn (Payment $payment) => [
                'tender' => $payment->tender->value,
                'provider' => $payment->providerName,
                'offline' => $payment->offline,
                'amount' => $payment->collected()->sen,
                'received' => $payment->received?->sen,
                'change' => $payment->change()?->sen,
            ], $payments),
            'change' => Money::sum(array_map(fn (Payment $payment) => $payment->change() ?? Money::zero(), $payments))->sen,
            'refunds' => array_map(fn (Refund $refund) => [
                'refunded_at' => DateTimeImmutable::createFromInterface($refund->refundedAt)->setTimezone($context->timezone)->format('Y-m-d\TH:i:sP'),
                'lines' => array_map(function (RefundedLine $refunded) use ($order): array {
                    $line = $order->line($refunded->lineId);

                    return [
                        'name' => $line?->name ?? '',
                        'quantity' => $refunded->quantity,
                        'amount' => $line === null ? 0 : $line->unitPrice()->multiply($refunded->quantity)->sen,
                    ];
                }, $refund->lines),
                'amount' => $refund->amount()->sen,
                'rounding' => $refund->rounding()->sen,
                'refunded' => $refund->paidBack()->sen,
                'payments' => array_map(fn (RefundPart $part) => [
                    'tender' => $part->tender->value,
                    'amount' => $part->paidBack()->sen,
                ], $refund->parts),
                'reason' => $refund->reason,
            ], $refunds),
            'refunded' => Money::sum(array_map(fn (Refund $refund) => $refund->paidBack(), $refunds))->sen,
            'url' => $token === null ? null : $context->receiptBaseUrl.$token,
        ];
    }

    /**
     * Which part of the split the payment pays: its number from 1 (a payment by amount, its place among the payments;
     * null for no part or one the split does not have), the split's part count (null by amount), and the part's
     * amount (the payment's by amount or with no part). Null on an order with no split.
     *
     * @return array{split_id: string, mode: string, number: ?int, parts: ?int, amount: int}|null
     */
    private static function part(Order $order, Payment $payment): ?array
    {
        $split = $order->split;
        if ($split === null) {
            return null;
        }
        $byAmount = $split->mode === SplitMode::Amount;
        $part = $byAmount || $payment->partId === null ? null : $split->part($payment->partId);
        $position = array_search($payment, $order->payments, true);

        return [
            'split_id' => $split->id,
            'mode' => $split->mode->value,
            'number' => $byAmount ? (int) $position + 1 : ($part === null ? null : $split->number($part->id)),
            'parts' => $byAmount ? null : count($split->parts),
            'amount' => ($part?->amount ?? $payment->amount)->sen,
        ];
    }

    /**
     * The check's share of a line, when another check shares it too: its weight of every check's weight for the line.
     *
     * @return array{weight: int, of: int}|null
     */
    private static function share(Order $order, SplitPart $check, string $lineId): ?array
    {
        $weight = $check->line($lineId)?->weight ?? 0;
        $of = 0;
        foreach ($order->split?->parts ?? [] as $part) {
            $of += array_sum(array_map(fn (SplitPartLine $line) => $line->lineId === $lineId ? $line->weight : 0, $part->lines));
        }

        return $weight === $of ? null : ['weight' => $weight, 'of' => $of];
    }

    /**
     * The refunds against the payment, each with only its part against it.
     *
     * @param  list<Refund>  $refunds
     * @return list<Refund>
     */
    private static function against(array $refunds, string $paymentId): array
    {
        $against = [];
        foreach ($refunds as $refund) {
            $parts = array_values(array_filter($refund->parts, fn (RefundPart $part) => $part->paymentId === $paymentId));
            if ($parts !== []) {
                $against[] = new Refund(
                    $refund->id, $refund->kind, $refund->lines, $refund->bill, $parts, $refund->reason, $refund->staffId,
                    $refund->approvedBy, $refund->refundedAt, $refund->businessDate, $refund->counterId,
                    $refund->drawerSessionId, $refund->commandId,
                );
            }
        }

        return $against;
    }
}
