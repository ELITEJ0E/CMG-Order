<?php

namespace App\Http\Receipts;

use App\Domain\Order\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Receipts\Receipts;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\Response;

/**
 * The e-receipt page the receipt's QR opens, `GET /r/{token}`: no sign-in, the token (128 random bits) is the key.
 * An order's token shows a paid order's receipt; a payment's token (B10: a split part's) shows that payment's receipt
 * whatever the order's state, as the money was paid. Any other token is not found, telling nothing. Kept out of search
 * engines, caches and referrers.
 */
final class ShowReceipt
{
    public function __invoke(string $token, Receipts $receipts): Response
    {
        // Across Tenants: the token is all the visitor has, and it is unique across them.
        $order = Order::query()
            ->withoutGlobalScope('tenant')
            ->where('receipt_token', $token)
            ->whereIn('status', [OrderStatus::Completed, OrderStatus::PartiallyRefunded, OrderStatus::Refunded])
            ->first();
        $payment = $order === null
            ? Payment::query()->withoutGlobalScope('tenant')->where('receipt_token', $token)->first()
            : null;
        $order ??= $payment === null ? null : Order::query()->withoutGlobalScope('tenant')->whereKey($payment->order_id)->first();

        abort_if($order === null, 404);

        $receipt = CurrentTenant::run($order->tenant_id, fn () => $receipts->document($order, $payment?->id));

        return response()
            ->view('receipts.show', ['receipt' => $receipt])
            ->withHeaders([
                'X-Robots-Tag' => 'noindex, nofollow',
                'Referrer-Policy' => 'no-referrer',
                'Cache-Control' => 'no-store, private',
            ]);
    }
}
