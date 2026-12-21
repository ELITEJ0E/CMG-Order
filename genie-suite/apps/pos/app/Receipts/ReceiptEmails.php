<?php

namespace App\Receipts;

use App\Models\ReceiptEmail;

/** Email receipts asked for at the till: each kept with its address and sent by a queued job once its command commits. */
final class ReceiptEmails
{
    /** @param  string|null  $paymentId  the payment whose receipt it is (B10); null for the order's own */
    public function queue(int $tenantId, string $orderId, string $commandId, string $address, ?string $paymentId = null): void
    {
        $email = (new ReceiptEmail)->forceFill([
            'tenant_id' => $tenantId,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'command_id' => $commandId,
            'address' => $address,
            'status' => ReceiptEmailStatus::Pending,
        ]);
        $email->save();

        SendReceiptEmail::dispatch($email->id)->afterCommit();
    }
}
