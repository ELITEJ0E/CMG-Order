<?php

namespace App\Customer\Messaging;

use App\Customer\Push\PushDeliveries;
use App\Customer\Push\PushMessage;
use App\Customer\Whatsapp\WhatsappDeliveries;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\MessageChannel;

/**
 * Hands the Members one channel of a send could not reach to the next channel of that send (ADR-046). Each channel's
 * message names the next (`next_channel`); the last names none, and a Member it cannot reach gets nothing.
 *
 * Call hand() inside the transaction that records why each Member was skipped, and dispatch() once it has committed.
 */
final class NextChannel
{
    /** @var list<array{0: MessageChannel, 1: list<int>}> */
    private array $queued = [];

    /**
     * Queues the Members on the next channel. False when there is none, and they get nothing.
     *
     * @param  list<string>  $memberIds
     */
    public function hand(SmsMessage|PushMessage|WhatsappMessage $from, array $memberIds): bool
    {
        $next = $from->next_channel;

        if ($next === null || $from->broadcast_id === null) {
            return false;
        }

        if ($memberIds !== []) {
            $this->queued[] = [$next, self::queue($next, $from->broadcast_id, $memberIds)];
        }

        return true;
    }

    /**
     * Sends what hand() queued, once its transaction has committed.
     */
    public function dispatch(int $tenantId): void
    {
        foreach ($this->queued as [$channel, $deliveryIds]) {
            self::send($channel, $tenantId, $deliveryIds);
        }

        $this->queued = [];
    }

    /**
     * Queues the Members on a channel's message of the send, leaving out those it already has.
     *
     * @param  list<string>  $memberIds
     * @return list<int> the Deliveries queued, to send
     */
    public static function queue(MessageChannel $channel, int $broadcastId, array $memberIds): array
    {
        return match ($channel) {
            MessageChannel::Sms => SmsDeliveries::queue(SmsMessage::query()->where('broadcast_id', $broadcastId)->firstOrFail(), $memberIds),
            MessageChannel::Push => PushDeliveries::queue(PushMessage::query()->where('broadcast_id', $broadcastId)->firstOrFail(), $memberIds),
            MessageChannel::Whatsapp => WhatsappDeliveries::queue(WhatsappMessage::query()->where('broadcast_id', $broadcastId)->firstOrFail(), $memberIds),
        };
    }

    /**
     * @param  list<int>  $deliveryIds
     */
    public static function send(MessageChannel $channel, int $tenantId, array $deliveryIds): void
    {
        match ($channel) {
            MessageChannel::Sms => SmsDeliveries::dispatch($tenantId, $deliveryIds),
            MessageChannel::Push => PushDeliveries::dispatch($tenantId, $deliveryIds),
            MessageChannel::Whatsapp => WhatsappDeliveries::dispatch($tenantId, $deliveryIds),
        };
    }
}
