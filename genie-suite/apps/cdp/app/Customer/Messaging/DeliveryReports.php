<?php

namespace App\Customer\Messaging;

use App\Tenancy\CurrentTenant;

/**
 * Applies a gateway's delivery report to its Delivery (slice 9, B5). Reports name only the gateway's message ID, so
 * the Delivery is found across Tenants first, then updated as its Tenant. A report never moves a Delivery backwards:
 * a late "sent" after "delivered" changes nothing.
 */
final class DeliveryReports
{
    /**
     * @return bool whether a Delivery had that message ID
     */
    public function apply(string $gateway, string $messageId, SmsDeliveryStatus $status): bool
    {
        // The only lookup without a current Tenant: the report says nothing else about whose message it was.
        $tenantId = SmsDelivery::query()->withoutGlobalScope('tenant')
            ->where('gateway', $gateway)->where('provider_message_id', $messageId)
            ->value('tenant_id');

        if ($tenantId === null) {
            return false;
        }

        CurrentTenant::run((int) $tenantId, function () use ($gateway, $messageId, $status): void {
            $delivery = SmsDelivery::query()->where('gateway', $gateway)->where('provider_message_id', $messageId)->first();

            match (true) {
                $delivery === null, ! in_array($delivery->status, [SmsDeliveryStatus::Sent, SmsDeliveryStatus::Sending], true) => null,
                $status === SmsDeliveryStatus::Delivered => $delivery->forceFill(['status' => $status, 'delivered_at' => now()])->save(),
                $status === SmsDeliveryStatus::Failed => $delivery->forceFill(['status' => $status, 'failure' => 'The telco could not deliver it.', 'failed_at' => now()])->save(),
                default => null,
            };
        });

        return true;
    }
}
