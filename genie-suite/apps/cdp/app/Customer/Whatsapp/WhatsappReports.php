<?php

namespace App\Customer\Whatsapp;

use App\Customer\CustomerDatabase;
use App\Customer\Messaging\NextChannel;
use App\Messaging\Whatsapp\WhatsappFailure;
use App\Tenancy\CurrentTenant;

/**
 * Applies Meta's report on one message to its Delivery (K2b): delivered, or failed with why. A number not on WhatsApp
 * is handed to the send's next channel (ADR-046). Reports name only the provider's message ID, so the Delivery is
 * found across Tenants first, then updated as its Tenant. A report never moves a Delivery backwards, and one for a
 * message not yet recorded finds nothing: the provider's webhook should be answered so that it is sent again.
 */
final class WhatsappReports
{
    /** The queue connection a report's job runs on: the Customer API's. */
    public const string QUEUE = CustomerDatabase::CONNECTION;

    /**
     * @param  WhatsappFailure|null  $failure  null when delivered
     * @return bool whether a Delivery had that message ID
     */
    public function apply(string $gateway, string $messageId, ?WhatsappFailure $failure): bool
    {
        // The only lookup without a current Tenant: the report says nothing else about whose message it was.
        $tenantId = WhatsappDelivery::query()->withoutGlobalScope('tenant')
            ->where('gateway', $gateway)->where('provider_message_id', $messageId)
            ->value('tenant_id');

        if ($tenantId === null) {
            return false;
        }

        CurrentTenant::run((int) $tenantId, function () use ($gateway, $messageId, $failure, $tenantId): void {
            $next = CustomerDatabase::transaction(function () use ($gateway, $messageId, $failure): NextChannel {
                $next = new NextChannel;
                $delivery = WhatsappDelivery::query()->where('gateway', $gateway)->where('provider_message_id', $messageId)
                    ->lockForUpdate()->with('message')->first();

                if ($delivery?->status !== WhatsappDeliveryStatus::Sent) {
                    return $next;
                }

                if ($failure === null) {
                    $delivery->forceFill(['status' => WhatsappDeliveryStatus::Delivered, 'delivered_at' => now()])->save();

                    return $next;
                }

                $delivery->forceFill([
                    'status' => WhatsappDeliveryStatus::Failed,
                    'failure_reason' => $failure,
                    'failure' => $failure->label(),
                    'failed_at' => now(),
                ]);

                if ($failure->handsOn() && $next->hand($delivery->message, [(string) $delivery->member_id])) {
                    $delivery->handed_on = true;
                }

                $delivery->save();

                return $next;
            });

            $next->dispatch((int) $tenantId);
        });

        return true;
    }
}
