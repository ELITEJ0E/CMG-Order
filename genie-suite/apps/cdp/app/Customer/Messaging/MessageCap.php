<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerDatabase;
use App\Customer\Push\PushDelivery;
use App\Customer\Push\PushDeliveryStatus;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappDeliveryStatus;

/**
 * The frequency cap over every marketing channel (slice 10, D10; slice 9c, D13): a Member gets at most the cap's
 * messages in its days, WhatsApp, SMS and push together (K2b). Tests have no Member, so they never count.
 */
final class MessageCap
{
    /**
     * Each Member's marketing messages within the cap's window: those sent, and those another job is sending now.
     * Each Member is locked for the rest of the transaction first, in order, so an SMS job and a push job claiming for
     * one Member at once count each other's Delivery rather than both sending. Call it inside a transaction.
     *
     * @param  list<string>  $memberIds
     * @return array<string, int>
     */
    public static function recentCounts(array $memberIds, MessagingRules $rules): array
    {
        if ($memberIds === []) {
            return [];
        }

        sort($memberIds);

        foreach (array_unique($memberIds) as $memberId) {
            CustomerDatabase::lockFor('message-cap:'.$memberId);
        }

        $since = $rules->capWindowStart(now());
        $counts = [];
        $sources = [
            [SmsDelivery::query(), SmsDeliveryStatus::Sending->value, [SmsDeliveryStatus::Sent->value, SmsDeliveryStatus::Delivered->value]],
            [PushDelivery::query(), PushDeliveryStatus::Sending->value, [PushDeliveryStatus::Sent->value]],
            [WhatsappDelivery::query(), WhatsappDeliveryStatus::Sending->value, [WhatsappDeliveryStatus::Sent->value, WhatsappDeliveryStatus::Delivered->value]],
        ];

        foreach ($sources as [$query, $sending, $sent]) {
            $rows = $query
                ->whereIn('member_id', $memberIds)
                ->where(fn ($query) => $query
                    ->where('status', $sending)
                    ->orWhere(fn ($query) => $query->whereIn('status', $sent)->where('sent_at', '>', $since)))
                ->groupBy('member_id')
                ->selectRaw('member_id, count(*) as recent')
                ->pluck('recent', 'member_id');

            foreach ($rows as $memberId => $recent) {
                $counts[$memberId] = ($counts[$memberId] ?? 0) + (int) $recent;
            }
        }

        return $counts;
    }
}
