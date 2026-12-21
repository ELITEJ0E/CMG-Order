<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Kitchen\KitchenStatus;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Payment\Payment;
use App\Domain\Payment\Tender;
use App\Domain\Receipt\ReceiptKind;
use App\Domain\Receipt\ReceiptRequest;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundedLine;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;
use App\Domain\Sync\Flag;
use App\Domain\Sync\Time;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * An order as JSON (resources/contracts/sync/order.schema.json): what the change feed carries, what the server keeps,
 * and what the shared cases expect. Amounts are sen; times are UTC with milliseconds (`2026-12-10T06:31:05.120Z`), as
 * the rest of the terminal API.
 */
final class OrderDocument
{
    /** @return array<string, mixed> */
    public static function toArray(Order $order): array
    {
        return [
            'id' => $order->id,
            'outlet_id' => $order->outletId,
            'counter_id' => $order->counterId,
            'device_id' => $order->deviceId,
            'type' => $order->type->value,
            'number' => $order->number,
            'display_number' => $order->displayNumber,
            'business_date' => $order->businessDate,
            'closed_business_date' => $order->closedBusinessDate,
            'status' => $order->status->value,
            'note' => $order->note,
            'lines' => array_map(fn (OrderLine $line) => [
                'id' => $line->id,
                'item_id' => $line->itemId,
                'item_code' => $line->itemCode,
                'category_id' => $line->categoryId,
                'name' => $line->name,
                'item_price' => $line->itemPrice->sen,
                'unit_price' => $line->unitPrice()->sen,
                'quantity' => $line->quantity,
                'options' => array_map(fn (SoldOption $option) => [
                    'group_id' => $option->groupId,
                    'option_id' => $option->optionId,
                    'name' => $option->name,
                    'price' => $option->price->sen,
                    'quantity' => $option->quantity,
                ], $line->options),
                'note' => $line->note,
                'takeaway' => $line->takeaway,
                'status' => $line->status->value,
                'discount_id' => $line->discountId,
                'round_id' => $line->roundId,
                'void_reason' => $line->voidReason,
            ], $order->lines),
            'discounts' => array_map(fn (OrderDiscount $discount) => [
                'discount_id' => $discount->discountId,
                'code' => $discount->code,
                'name' => $discount->name,
                ...$discount->terms->toArray(),
                'taken' => $discount->taken->sen,
                'line_id' => $discount->lineId,
            ], $order->discounts),
            'payments' => array_map(fn (Payment $payment) => [
                'id' => $payment->id,
                'tender' => $payment->tender->value,
                'amount' => $payment->amount->sen,
                'rounding' => $payment->rounding->sen,
                'received' => $payment->received?->sen,
                'change' => $payment->change()?->sen,
                'offline' => $payment->offline,
                'reason' => $payment->reason,
                'provider' => $payment->provider,
                'provider_name' => $payment->providerName,
                'approval_code' => $payment->approvalCode,
                'trace_number' => $payment->traceNumber,
                'reference' => $payment->reference,
                'staff_id' => $payment->staffId,
                'taken_at' => self::time($payment->takenAt),
                'business_date' => $payment->businessDate,
                'counter_id' => $payment->counterId,
                'drawer_session_id' => $payment->drawerSessionId,
                'part_id' => $payment->partId,
                'receipt_token' => $payment->receiptToken,
            ], $order->payments),
            'bill' => $order->bill->toArray(),
            'server_bill' => $order->serverBill->toArray(),
            'flags' => Flag::listToArray($order->flags),
            'cancel_reason' => $order->cancelReason,
            'void_reason' => $order->voidReason,
            'receipt_token' => $order->receiptToken,
            'receipts' => array_map(fn (ReceiptRequest $receipt) => [
                'kind' => $receipt->kind->value,
                'staff_id' => $receipt->staffId,
                'requested_at' => self::time($receipt->requestedAt),
                'command_id' => $receipt->commandId,
                'payment_id' => $receipt->paymentId,
            ], $order->receipts),
            'refunds' => array_map(fn (Refund $refund) => [
                'id' => $refund->id,
                'kind' => $refund->kind->value,
                'lines' => array_map(fn (RefundedLine $line) => ['line_id' => $line->lineId, 'quantity' => $line->quantity], $refund->lines),
                'bill' => $refund->bill?->toArray(),
                'payments' => array_map(fn (RefundPart $part) => [
                    'payment_id' => $part->paymentId,
                    'tender' => $part->tender->value,
                    'amount' => $part->amount->sen,
                    'rounding' => $part->rounding->sen,
                ], $refund->parts),
                'reason' => $refund->reason,
                'staff_id' => $refund->staffId,
                'approved_by' => $refund->approvedBy,
                'refunded_at' => self::time($refund->refundedAt),
                'business_date' => $refund->businessDate,
                'counter_id' => $refund->counterId,
                'drawer_session_id' => $refund->drawerSessionId,
                'command_id' => $refund->commandId,
            ], $order->refunds),
            'split' => $order->split === null ? null : [
                'id' => $order->split->id,
                'mode' => $order->split->mode->value,
                'parts' => array_map(fn (SplitPart $part) => $part->toArray(), $order->split->parts),
                'set_at' => self::time($order->split->setAt),
                'set_by' => $order->split->setBy,
            ],
            'member' => $order->member?->toArray(),
            'tax_invoice' => $order->taxInvoice?->toArray(),
            'training_session_id' => $order->trainingSessionId,
            'table_id' => $order->tableId,
            'guests' => $order->guests,
            'seated_at' => $order->seatedAt === null ? null : self::time($order->seatedAt),
            'rounds' => array_map(fn (Round $round) => [
                'id' => $round->id,
                'sent_at' => self::time($round->sentAt),
                'sent_by' => $round->sentBy,
                'device_id' => $round->deviceId,
                'status' => $round->status->value,
                'status_at' => self::time($round->statusAt),
            ], $order->rounds),
            'bill_printed_at' => $order->billPrintedAt === null ? null : self::time($order->billPrintedAt),
            'bill_printed_by' => $order->billPrintedBy,
            'merged_into' => $order->mergedInto,
            'opened_by' => $order->openedBy,
            'opened_at' => self::time($order->openedAt),
            'held_at' => $order->heldAt === null ? null : self::time($order->heldAt),
            'closed_at' => $order->closedAt === null ? null : self::time($order->closedAt),
            'closed_by' => $order->closedBy,
            'changed_at' => self::time($order->changedAt),
            'revision' => $order->revision,
        ];
    }

    /**
     * An order from its document: one this code wrote (the server's store, a case's starting state), so it is trusted
     * to be well formed.
     *
     * @param  array<string, mixed>  $document
     */
    public static function fromArray(array $document): Order
    {
        return new Order(
            id: $document['id'],
            outletId: $document['outlet_id'],
            counterId: $document['counter_id'],
            deviceId: $document['device_id'],
            type: OrderType::from($document['type']),
            number: $document['number'],
            displayNumber: $document['display_number'],
            businessDate: $document['business_date'],
            closedBusinessDate: $document['closed_business_date'],
            status: OrderStatus::from($document['status']),
            note: $document['note'],
            lines: array_map(fn (array $line) => new OrderLine(
                id: $line['id'],
                itemId: $line['item_id'],
                itemCode: $line['item_code'],
                categoryId: $line['category_id'],
                name: $line['name'],
                itemPrice: Money::sen($line['item_price']),
                quantity: $line['quantity'],
                options: array_map(fn (array $option) => new SoldOption(
                    $option['group_id'],
                    $option['option_id'],
                    $option['name'],
                    Money::sen($option['price']),
                    $option['quantity'],
                ), $line['options']),
                note: $line['note'],
                takeaway: $line['takeaway'],
                status: LineStatus::from($line['status']),
                discountId: $line['discount_id'],
                roundId: $line['round_id'],
                voidReason: $line['void_reason'],
            ), $document['lines']),
            discounts: array_map(fn (array $discount) => new OrderDiscount(
                discountId: $discount['discount_id'],
                code: $discount['code'],
                name: $discount['name'],
                terms: new DiscountTerms(
                    level: DiscountLevel::from($discount['level']),
                    rate: $discount['percent_bp'] === null ? null : Rate::basisPoints($discount['percent_bp']),
                    amount: $discount['amount'] === null ? null : Money::sen($discount['amount']),
                    cap: $discount['cap'] === null ? null : Money::sen($discount['cap']),
                    categoryId: $discount['category_id'],
                ),
                taken: Money::sen($discount['taken']),
                lineId: $discount['line_id'],
            ), $document['discounts']),
            payments: array_map(fn (array $payment) => new Payment(
                id: $payment['id'],
                tender: Tender::from($payment['tender']),
                amount: Money::sen($payment['amount']),
                rounding: Money::sen($payment['rounding']),
                received: $payment['received'] === null ? null : Money::sen($payment['received']),
                offline: $payment['offline'],
                reason: $payment['reason'],
                provider: $payment['provider'],
                providerName: $payment['provider_name'],
                approvalCode: $payment['approval_code'],
                traceNumber: $payment['trace_number'],
                reference: $payment['reference'],
                staffId: $payment['staff_id'],
                takenAt: new DateTimeImmutable($payment['taken_at']),
                businessDate: $payment['business_date'],
                counterId: $payment['counter_id'],
                drawerSessionId: $payment['drawer_session_id'],
                partId: $payment['part_id'],
                receiptToken: $payment['receipt_token'],
            ), $document['payments']),
            bill: BillTotals::fromArray($document['bill']),
            serverBill: BillTotals::fromArray($document['server_bill']),
            flags: Flag::listFromArray($document['flags']),
            cancelReason: $document['cancel_reason'],
            voidReason: $document['void_reason'],
            receiptToken: $document['receipt_token'],
            receipts: array_map(fn (array $receipt) => new ReceiptRequest(
                ReceiptKind::from($receipt['kind']),
                $receipt['staff_id'],
                new DateTimeImmutable($receipt['requested_at']),
                $receipt['command_id'],
                $receipt['payment_id'],
            ), $document['receipts']),
            refunds: array_map(fn (array $refund) => new Refund(
                id: $refund['id'],
                kind: RefundKind::from($refund['kind']),
                lines: array_map(fn (array $line) => new RefundedLine($line['line_id'], $line['quantity']), $refund['lines']),
                bill: $refund['bill'] === null ? null : BillTotals::fromArray($refund['bill']),
                parts: array_map(fn (array $part) => new RefundPart(
                    $part['payment_id'],
                    Tender::from($part['tender']),
                    Money::sen($part['amount']),
                    Money::sen($part['rounding']),
                ), $refund['payments']),
                reason: $refund['reason'],
                staffId: $refund['staff_id'],
                approvedBy: $refund['approved_by'],
                refundedAt: new DateTimeImmutable($refund['refunded_at']),
                businessDate: $refund['business_date'],
                counterId: $refund['counter_id'],
                drawerSessionId: $refund['drawer_session_id'],
                commandId: $refund['command_id'],
            ), $document['refunds']),
            split: $document['split'] === null ? null : new OrderSplit(
                id: $document['split']['id'],
                mode: SplitMode::from($document['split']['mode']),
                parts: array_map(SplitPart::fromArray(...), $document['split']['parts']),
                setAt: new DateTimeImmutable($document['split']['set_at']),
                setBy: $document['split']['set_by'],
            ),
            member: $document['member'] === null ? null : OrderMember::fromArray($document['member']),
            taxInvoice: $document['tax_invoice'] === null ? null : OrderTaxInvoice::fromArray($document['tax_invoice']),
            trainingSessionId: $document['training_session_id'],
            tableId: $document['table_id'],
            guests: $document['guests'],
            seatedAt: $document['seated_at'] === null ? null : new DateTimeImmutable($document['seated_at']),
            rounds: array_map(fn (array $round) => new Round(
                $round['id'],
                new DateTimeImmutable($round['sent_at']),
                $round['sent_by'],
                $round['device_id'],
                KitchenStatus::from($round['status']),
                new DateTimeImmutable($round['status_at']),
            ), $document['rounds']),
            billPrintedAt: $document['bill_printed_at'] === null ? null : new DateTimeImmutable($document['bill_printed_at']),
            billPrintedBy: $document['bill_printed_by'],
            mergedInto: $document['merged_into'],
            openedBy: $document['opened_by'],
            openedAt: new DateTimeImmutable($document['opened_at']),
            heldAt: $document['held_at'] === null ? null : new DateTimeImmutable($document['held_at']),
            closedAt: $document['closed_at'] === null ? null : new DateTimeImmutable($document['closed_at']),
            closedBy: $document['closed_by'],
            changedAt: new DateTimeImmutable($document['changed_at']),
            revision: $document['revision'],
        );
    }

    /** A time as the documents write it: UTC, with milliseconds. */
    public static function time(DateTimeInterface $time): string
    {
        return Time::format($time);
    }
}
