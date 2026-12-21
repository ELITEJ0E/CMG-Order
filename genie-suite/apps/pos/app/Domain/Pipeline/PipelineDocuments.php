<?php

declare(strict_types=1);

namespace App\Domain\Pipeline;

use App\Domain\Bill\Charges;
use App\Domain\Cdp\PosEvents;
use App\Domain\Order\Order;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderStatus;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundPart;
use LogicException;

/**
 * An order and a refund of its lines as the data pipeline loads them (B13; resources/contracts/pipeline): the CDP's
 * mapping (PosEvents) with what the warehouse needs beside it, so the CDP and the warehouse never disagree on a sale.
 * Money in sen, times in UTC, business dates the outlet's.
 *
 * Personal data never leaves the POS this way: these documents are built without the member (PosEvents::order(), not
 * orderCompleted()), and carry no staff, note, table or receipt address. Their JSON Schemas refuse any other field.
 */
final class PipelineDocuments
{
    /**
     * A sold or voided order, keys in the order the Demo Tenants' documents have them (data-pipeline/genie). A voided
     * order never completed: `completed_at` is null and `voided_at` is when it was voided.
     *
     * @return array<string, mixed>
     */
    public static function order(Order $order, Charges $charges): array
    {
        $data = PosEvents::order($order, $charges);
        $voided = $order->status === OrderStatus::Voided;

        return [
            'pos_order_id' => $data['pos_order_id'],
            'order_version' => $data['order_version'],
            'outlet_id' => $data['outlet_id'],
            'business_date' => $data['business_date'],
            'placed_at' => OrderDocument::time($order->openedAt),
            'completed_at' => $voided ? null : $data['completed_at'],
            'voided_at' => $voided ? $data['completed_at'] : null,
            'captured_offline' => $data['captured_offline'],
            'channel' => $data['channel'],
            'order_type' => $data['order_type'],
            'lines' => $data['lines'],
            'totals' => $data['totals'],
            'payments' => $data['payments'],
        ];
    }

    /**
     * A refund of the order's lines (a `sale` refund), filed under the business day it was made on: what it paid back and its net,
     * shared over its lines as the CDP's `OrderRefunded` shares it, and how, one entry per part. No `order_version`:
     * a refund never changes, and the order's revision is not the refund's.
     *
     * @return array<string, mixed>
     */
    public static function refund(Order $order, Refund $refund): array
    {
        $data = PosEvents::orderRefunded($order, $refund);

        return [
            'pos_order_id' => $data['pos_order_id'],
            'refund_id' => $refund->id,
            'outlet_id' => $order->outletId,
            'business_date' => $refund->businessDate,
            'refunded_at' => OrderDocument::time($refund->refundedAt),
            'lines' => $data['lines'],
            'refund_total' => $data['refund_total'],
            'net' => $refund->bill?->net->sen ?? throw new LogicException("Refund {$refund->id} has no net: it pays back a payment."),
            'payments' => array_map(fn (RefundPart $part) => [
                'method' => $part->tender->value,
                'amount' => $part->paidBack()->sen,
            ], $refund->parts),
        ];
    }
}
