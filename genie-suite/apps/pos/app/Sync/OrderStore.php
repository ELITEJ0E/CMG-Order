<?php

namespace App\Sync;

use App\Domain\Order\BillTotals;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDiscount;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderLine;
use App\Domain\Order\SoldOption;
use App\Domain\Payment\Payment;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundedLine;
use App\Domain\Refund\RefundPart;
use App\Models\Order as OrderRecord;
use App\Models\OrderDiscount as OrderDiscountRecord;
use App\Models\OrderFlag as OrderFlagRecord;
use App\Models\OrderLine as OrderLineRecord;
use App\Models\Payment as PaymentRecord;
use App\Models\Refund as RefundRecord;
use LogicException;

/**
 * Orders as the server keeps them: the document the reducer answered, and its projection (the order's columns, its
 * lines and discounts, its new payments, refunds and flags), written together in the command's transaction. Never a
 * practice order: those stay on the tablet (B15r).
 */
final class OrderStore
{
    /**
     * The order with the ID, locked for the rest of the transaction; null when there is none.
     *
     * Read across Tenants on purpose: order IDs are made by devices, so one could name another Tenant's order. The
     * reducer refuses any order not at the device's outlet as not found, without telling which; and an order opened
     * with an ID taken anywhere is refused as existing, not a database error.
     */
    public function lockForUpdate(string $id): ?Order
    {
        $record = OrderRecord::query()->withoutGlobalScope('tenant')->lockForUpdate()->find($id);

        return $record === null ? null : OrderDocument::fromArray($record->document);
    }

    /**
     * Writes the order as the reducer answered it, with the payments, refunds and flags `$before` did not have.
     * `$change` is the number of the feed change the write makes: kept on the new payments and refunds, as the
     * order's `closed_change` when this write closes it, so the Z-report of that range counts them, and as its
     * `last_change`, the pipeline's cursor (B13).
     *
     * A tripwire (B15r): a practice order never gets here, since the reducer refuses any `OrderOpened` naming a
     * training session. Every order the server keeps passes through this, so nothing of practice reaches `orders`, the
     * feed, the CDP, the pipeline, the e-receipt page or tax invoices.
     *
     * @throws LogicException for an order with a training session
     */
    public function save(Order $order, ?Order $before, int $tenantId, int $change): void
    {
        if ($order->isTraining()) {
            throw new LogicException("Order {$order->id} is a training order: practice orders stay on the tablet (B15r).");
        }

        $document = OrderDocument::toArray($order);
        $record = OrderRecord::query()->find($order->id) ?? (new OrderRecord)->forceFill(['id' => $order->id, 'tenant_id' => $tenantId]);

        $record->forceFill([
            'outlet_id' => $order->outletId,
            'counter_id' => $order->counterId,
            'device_id' => $order->deviceId,
            'type' => $order->type,
            'number' => $order->number,
            'display_number' => $order->displayNumber,
            'business_date' => $order->businessDate,
            'closed_business_date' => $order->closedBusinessDate,
            'closed_change' => $order->closedBusinessDate !== null && $before?->closedBusinessDate === null ? $change : $record->closed_change,
            'status' => $order->status,
            'note' => $order->note,
            'cancel_reason' => $order->cancelReason,
            'void_reason' => $order->voidReason,
            'table_id' => $order->tableId,
            'guests' => $order->guests,
            'seated_at' => $order->seatedAt,
            'bill_printed_at' => $order->billPrintedAt,
            'bill_printed_by' => $order->billPrintedBy,
            'merged_into' => $order->mergedInto,
            'in_kitchen' => $order->inKitchen(),
            'member_id' => $order->member?->memberId,
            'gross' => $order->bill->gross->sen,
            'discount' => $order->bill->discount->sen,
            'net' => $order->bill->net->sen,
            'service_charge' => $order->bill->serviceCharge->sen,
            'tax' => $order->bill->tax->sen,
            'total' => $order->bill->total->sen,
            'rounding' => $order->rounding()->sen,
            'paid' => $order->collected()->sen,
            'refunded' => $order->paidBack()->sen,
            'receipt_token' => $order->receiptToken,
            'flagged' => $order->flags !== [],
            'opened_by' => $order->openedBy,
            'opened_at' => $order->openedAt,
            'held_at' => $order->heldAt,
            'closed_at' => $order->closedAt,
            'closed_by' => $order->closedBy,
            'changed_at' => $order->changedAt,
            'revision' => $order->revision,
            'last_change' => $change,
            'document' => $document,
        ])->save();

        // The lines are a projection: written again whole, in the order's order.
        OrderLineRecord::query()->where('order_id', $order->id)->delete();
        if ($order->lines !== []) {
            OrderLineRecord::query()->insert(array_map(
                fn (OrderLine $line, int $position) => $this->lineRow($order, $line, $position, $tenantId),
                $order->lines,
                array_keys($order->lines),
            ));
        }

        // So are the discounts.
        OrderDiscountRecord::query()->where('order_id', $order->id)->delete();
        if ($order->discounts !== []) {
            OrderDiscountRecord::query()->insert(array_map(
                fn (OrderDiscount $discount, int $position) => $this->discountRow($order, $discount, $position, $tenantId),
                $order->discounts,
                array_keys($order->discounts),
            ));
        }

        // Payments are final once taken: only the new ones are written.
        $payments = array_slice($order->payments, count($before?->payments ?? []));
        if ($payments !== []) {
            PaymentRecord::query()->insert(array_map(fn (Payment $payment) => $this->paymentRow($order, $payment, $tenantId, $change), $payments));
        }

        // So are refunds.
        $refunds = array_slice($order->refunds, count($before?->refunds ?? []));
        if ($refunds !== []) {
            RefundRecord::query()->insert(array_map(fn (Refund $refund) => $this->refundRow($order, $refund, $tenantId, $change), $refunds));
        }

        foreach (array_slice($order->flags, count($before?->flags ?? [])) as $flag) {
            (new OrderFlagRecord)->forceFill([
                'tenant_id' => $tenantId,
                'order_id' => $order->id,
                'command_id' => $flag->commandId,
                'code' => $flag->code,
                'detail' => $flag->detail,
            ])->save();
        }
    }

    /** @return array<string, mixed> */
    private function lineRow(Order $order, OrderLine $line, int $position, int $tenantId): array
    {
        return [
            'id' => $line->id,
            'tenant_id' => $tenantId,
            'order_id' => $order->id,
            'position' => $position,
            'item_id' => $line->itemId,
            'item_code' => $line->itemCode,
            'category_id' => $line->categoryId,
            'name' => $line->name,
            'item_price' => $line->itemPrice->sen,
            'unit_price' => $line->unitPrice()->sen,
            'quantity' => $line->quantity,
            'options' => json_encode(array_map(fn (SoldOption $option) => [
                'group_id' => $option->groupId,
                'option_id' => $option->optionId,
                'name' => $option->name,
                'price' => $option->price->sen,
                'quantity' => $option->quantity,
            ], $line->options), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'note' => $line->note,
            'takeaway' => $line->takeaway,
            'status' => $line->status->value,
            'discount_id' => $line->discountId,
            'round_id' => $line->roundId,
            'void_reason' => $line->voidReason,
        ];
    }

    /** @return array<string, mixed> */
    private function discountRow(Order $order, OrderDiscount $discount, int $position, int $tenantId): array
    {
        return [
            'order_id' => $order->id,
            'discount_id' => $discount->discountId,
            'tenant_id' => $tenantId,
            'position' => $position,
            'code' => $discount->code,
            'name' => $discount->name,
            'level' => $discount->terms->level->value,
            'percent_bp' => $discount->terms->rate?->basisPoints,
            'amount' => $discount->terms->amount?->sen,
            'cap' => $discount->terms->cap?->sen,
            'category_id' => $discount->terms->categoryId,
            'taken' => $discount->taken->sen,
            'line_id' => $discount->lineId,
        ];
    }

    /** @return array<string, mixed> */
    private function refundRow(Order $order, Refund $refund, int $tenantId, int $change): array
    {
        $figures = $refund->bill?->toArray() ?? array_fill_keys(BillTotals::FIELDS, null);

        return [
            'order_id' => $order->id,
            'id' => $refund->id,
            'tenant_id' => $tenantId,
            'outlet_id' => $order->outletId,
            'kind' => $refund->kind->value,
            'lines' => json_encode(array_map(fn (RefundedLine $line) => ['line_id' => $line->lineId, 'quantity' => $line->quantity], $refund->lines), JSON_THROW_ON_ERROR),
            ...$figures,
            'amount' => $refund->amount()->sen,
            'rounding' => $refund->rounding()->sen,
            'refunded' => $refund->paidBack()->sen,
            'payments' => json_encode(array_map(fn (RefundPart $part) => [
                'payment_id' => $part->paymentId,
                'tender' => $part->tender->value,
                'amount' => $part->amount->sen,
                'rounding' => $part->rounding->sen,
            ], $refund->parts), JSON_THROW_ON_ERROR),
            'reason' => $refund->reason,
            'staff_id' => $refund->staffId,
            'approved_by' => $refund->approvedBy,
            'refunded_at' => $refund->refundedAt,
            'business_date' => $refund->businessDate,
            'counter_id' => $refund->counterId,
            'drawer_session_id' => $refund->drawerSessionId,
            'command_id' => $refund->commandId,
            'change_number' => $change,
        ];
    }

    /** @return array<string, mixed> */
    private function paymentRow(Order $order, Payment $payment, int $tenantId, int $change): array
    {
        return [
            'order_id' => $order->id,
            'id' => $payment->id,
            'tenant_id' => $tenantId,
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
            'taken_at' => $payment->takenAt,
            'business_date' => $payment->businessDate,
            'counter_id' => $payment->counterId,
            'drawer_session_id' => $payment->drawerSessionId,
            'part_id' => $payment->partId,
            'receipt_token' => $payment->receiptToken,
            'change_number' => $change,
        ];
    }
}
