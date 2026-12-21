<?php

declare(strict_types=1);

namespace App\Domain\Einvoice;

use App\Domain\Money\Money;
use App\Domain\Order\Order;
use App\Domain\Payment\Payment;
use App\Domain\Payment\Tender;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;
use LogicException;

/**
 * One sale, or one sale refund, as a consolidated e-invoice or consolidated refund note counts it (B14c): the receipt
 * it is (the day its number belongs to, the counter, the number) and the device's figures (ADR-050): the order's
 * `bill`, its sale cash rounding and tenders as a full invoice has them; or the refund's `bill`, rounding and tenders.
 */
final readonly class ConsolidatedEntry
{
    /** @param  list<Tender>  $tenders */
    public function __construct(
        public string $businessDate,
        public string $counterId,
        public int $number,
        public string $displayNumber,
        public Money $gross,
        public Money $discount,
        public Money $net,
        public Money $serviceCharge,
        public Money $tax,
        public Money $total,
        public Money $rounding,
        public array $tenders,
    ) {}

    /** The order's sale, as sold. */
    public static function sale(Order $order): self
    {
        if (! $order->status->isSold()) {
            throw new LogicException("Order {$order->id} is not sold: it is in no consolidated e-invoice.");
        }

        return new self(
            businessDate: $order->businessDate,
            counterId: $order->counterId,
            number: $order->number,
            displayNumber: $order->displayNumber,
            gross: $order->bill->gross,
            discount: $order->bill->discount,
            net: $order->bill->net,
            serviceCharge: $order->bill->serviceCharge,
            tax: $order->bill->tax,
            total: $order->bill->total,
            rounding: EinvoiceDocument::saleRounding($order),
            tenders: array_map(fn (Payment $payment) => $payment->tender, EinvoiceDocument::salePayments($order)),
        );
    }

    /** One sale refund of the order: the refunded receipt's day and number, the refund's figures. */
    public static function refund(Order $order, Refund $refund): self
    {
        if ($refund->kind !== RefundKind::Sale || $refund->bill === null) {
            throw new LogicException("Refund {$refund->id} pays back a payment: it refunds nothing a consolidated e-invoice sold.");
        }

        return new self(
            businessDate: $order->businessDate,
            counterId: $order->counterId,
            number: $order->number,
            displayNumber: $order->displayNumber,
            gross: $refund->bill->gross,
            discount: $refund->bill->discount,
            net: $refund->bill->net,
            serviceCharge: $refund->bill->serviceCharge,
            tax: $refund->bill->tax,
            total: $refund->bill->total,
            rounding: $refund->rounding(),
            tenders: array_map(fn (RefundPart $part) => $part->tender, $refund->parts),
        );
    }
}
