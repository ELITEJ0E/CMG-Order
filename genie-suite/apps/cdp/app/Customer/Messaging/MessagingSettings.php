<?php

namespace App\Customer\Messaging;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;

/**
 * The current Tenant's Messaging Rules for the rest of the CDP (slice 10, D10): staff read and change them here, and
 * Campaigns read them to refuse a send time inside the quiet hours. DeliverSms applies them.
 */
final class MessagingSettings
{
    public function __construct(private readonly ChangeLog $log) {}

    public function rules(): MessagingRules
    {
        return TenantMessagingRules::query()->first()?->rules() ?? MessagingRules::defaults();
    }

    /**
     * Saves them, with what changed in the Change Log (HITL 64).
     */
    public function save(MessagingRules $rules, int $userId): void
    {
        CustomerDatabase::transaction(function () use ($rules, $userId): void {
            TenantMessagingRules::query()->lockForUpdate()->first();
            $before = $this->rules()->toArray();

            TenantMessagingRules::query()->updateOrCreate([], [
                'quiet_from' => $rules->quietFrom,
                'quiet_until' => $rules->quietUntil,
                'cap_messages' => $rules->capMessages,
                'cap_days' => $rules->capDays,
                'channel_order' => $rules->toArray()['channel_order'],
                'updated_by' => $userId,
            ]);

            $changes = [];

            foreach ($rules->toArray() as $field => $after) {
                if ($before[$field] !== $after) {
                    $changes[$field] = [$before[$field], $after];
                }
            }

            if ($changes !== []) {
                $this->log->record($userId, ChangeArea::Messaging, 'messaging_settings.update', ['messaging_settings'], $changes);
            }
        });
    }
}
