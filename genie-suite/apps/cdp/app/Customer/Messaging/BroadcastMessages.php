<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerDatabase;
use App\Customer\Push\OutgoingPush;
use App\Customer\Push\PushDeliveries;
use App\Customer\Push\PushDelivery;
use App\Customer\Push\PushMessage;
use App\Customer\Whatsapp\WhatsappDeliveries;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\BroadcastSms;
use App\Messaging\MessageChannel;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\WhatsappText;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Collection;

/**
 * Queues one Broadcast's message for its Members (ADR-046): one message a channel, in the order they are tried, each
 * naming the next; every Member queued on the first, and handed on by each channel that cannot reach them. Calling it
 * again for the same Broadcast queues no Member twice. An ID the Customer API has no Member for is left out; a deleted
 * Member keeps their Delivery, skipped when it runs.
 *
 * A send's queued Deliveries wait while its Campaign is paused, and are skipped once it ends (K2e): each channel's job
 * asks claimable() before it claims a batch. A batch already claimed goes out.
 */
final readonly class BroadcastMessages
{
    /** Each channel's message, by channel. */
    private const array MESSAGES = ['sms' => SmsMessage::class, 'push' => PushMessage::class, 'whatsapp' => WhatsappMessage::class];

    /** Each channel's Deliveries, and the column naming their message. */
    private const array DELIVERIES = [
        'sms' => [SmsDelivery::class, 'sms_message_id'],
        'push' => [PushDelivery::class, 'push_message_id'],
        'whatsapp' => [WhatsappDelivery::class, 'whatsapp_message_id'],
    ];

    public function __construct(private SmsDeliveries $sms, private PushDeliveries $push, private WhatsappDeliveries $whatsapp) {}

    /**
     * @param  list<SmsText|BroadcastSms|OutgoingPush|WhatsappText>  $messages  in the order they are tried
     * @param  list<string>  $memberIds
     * @return int the Deliveries queued on the first channel
     */
    public function send(int $broadcastId, array $messages, array $memberIds): int
    {
        if ($messages === []) {
            return 0;
        }

        $first = self::channel($messages[0]);
        $queued = CustomerDatabase::transaction(function () use ($broadcastId, $messages, $memberIds, $first): array {
            $next = null;

            foreach (array_reverse($messages) as $message) {
                match (true) {
                    $message instanceof SmsText => $this->sms->prepare($broadcastId, new BroadcastSms($message), $next),
                    $message instanceof BroadcastSms => $this->sms->prepare($broadcastId, $message, $next),
                    $message instanceof OutgoingPush => $this->push->prepare($broadcastId, $message, $next),
                    $message instanceof WhatsappText => $this->whatsapp->prepare($broadcastId, $message, $next),
                };
                $next = self::channel($message);
            }

            return NextChannel::queue($first, $broadcastId, array_values(array_unique($memberIds)));
        });

        NextChannel::send($first, app(CurrentTenant::class)->id(), $queued);

        return count($queued);
    }

    /**
     * Holds the Broadcasts' queued Deliveries, on every channel, until resume(). Ended ones stay ended.
     *
     * @param  list<int>  $broadcastIds
     */
    public function pause(array $broadcastIds): void
    {
        CustomerDatabase::transaction(function () use ($broadcastIds): void {
            foreach (self::MESSAGES as $message) {
                $message::query()->whereIn('broadcast_id', $broadcastIds)->whereNull('paused_at')->whereNull('cancelled_at')->update(['paused_at' => now()]);
            }
        });
    }

    /**
     * Sends what pause() held: each channel's queued Deliveries, but those held for the quiet hours, which go when
     * they end.
     *
     * @param  list<int>  $broadcastIds
     */
    public function resume(array $broadcastIds): void
    {
        $queued = CustomerDatabase::transaction(function () use ($broadcastIds): array {
            $queued = [];

            foreach (self::MESSAGES as $channel => $message) {
                $ids = $message::query()->whereIn('broadcast_id', $broadcastIds)->whereNotNull('paused_at')->pluck('id')->all();

                if ($ids === []) {
                    continue;
                }

                $message::query()->whereKey($ids)->update(['paused_at' => null]);
                [$delivery, $key] = self::DELIVERIES[$channel];
                $delivery::query()->whereIn($key, $ids)->where('status', 'queued')
                    ->where(fn ($query) => $query->whereNull('held_until')->orWhere('held_until', '<=', now()))
                    ->orderBy('id')->get(['id', $key])
                    ->groupBy($key)
                    ->each(function ($deliveries) use (&$queued, $channel): void {
                        $queued[] = [MessageChannel::from($channel), $deliveries->modelKeys()];
                    });
            }

            return $queued;
        });

        foreach ($queued as [$channel, $deliveryIds]) {
            NextChannel::send($channel, app(CurrentTenant::class)->id(), array_values($deliveryIds));
        }
    }

    /**
     * Skips the Broadcasts' queued Deliveries for good, on every channel, and any Member handed on to them later.
     *
     * @param  list<int>  $broadcastIds
     */
    public function cancel(array $broadcastIds): void
    {
        CustomerDatabase::transaction(function () use ($broadcastIds): void {
            foreach (self::MESSAGES as $channel => $message) {
                $ids = $message::query()->whereIn('broadcast_id', $broadcastIds)->whereNull('cancelled_at')->pluck('id')->all();

                if ($ids === []) {
                    continue;
                }

                $message::query()->whereKey($ids)->update(['paused_at' => null, 'cancelled_at' => now()]);
                [$delivery, $key] = self::DELIVERIES[$channel];
                $delivery::query()->whereIn($key, $ids)->where('status', 'queued')
                    ->update(['status' => 'skipped', 'skip_reason' => SkipReason::Cancelled->value]);
            }
        });
    }

    /**
     * How many Members a WhatsApp failed for in these Broadcasts, each once, a test's left out (CP-27: the Campaign
     * page's View N Failed Members).
     *
     * @param  list<int>  $broadcastIds
     */
    public function whatsappFailedMembers(array $broadcastIds): int
    {
        return $broadcastIds === [] ? 0 : WhatsappDeliveries::failedMembers($broadcastIds)->distinct()->count('member_id');
    }

    /**
     * How far each Broadcast's message has gone on every channel (the Campaign page's sends, K6): Queued, those of them
     * held for the quiet hours or WhatsApp's daily limit, Sent (SMS and WhatsApp counting their delivered ones),
     * WhatsApp's sent and delivered, Failed, and what it has cost so far, in sen. Null for a Broadcast with no message.
     *
     * @param  list<int>  $broadcastIds
     * @return array<int, array{queued: int, held: int, sent: int, whatsappSent: int, whatsappDelivered: int, failed: int, cost: int}|null>
     */
    public function progress(array $broadcastIds): array
    {
        if ($broadcastIds === []) {
            return [];
        }

        $sms = $this->sms->summaries($broadcastIds);
        $push = $this->push->summaries($broadcastIds);
        $whatsapp = $this->whatsapp->summaries($broadcastIds);

        return collect($broadcastIds)->mapWithKeys(function (int $id) use ($sms, $push, $whatsapp): array {
            $text = $sms[$id] ?? null;
            $app = $push[$id] ?? null;
            $wa = $whatsapp[$id] ?? null;

            if ($text === null && $app === null && $wa === null) {
                return [$id => null];
            }

            return [$id => [
                'queued' => ($text['queued'] ?? 0) + ($app['queued'] ?? 0) + ($wa['queued'] ?? 0),
                'held' => $wa['held'] ?? 0,
                'sent' => ($text['sent'] ?? 0) + ($text['delivered'] ?? 0) + ($app['sent'] ?? 0) + ($wa['sent'] ?? 0) + ($wa['delivered'] ?? 0),
                'whatsappSent' => ($wa['sent'] ?? 0) + ($wa['delivered'] ?? 0),
                'whatsappDelivered' => $wa['delivered'] ?? 0,
                'failed' => ($text['failed'] ?? 0) + ($app['failed'] ?? 0) + ($wa['failed'] ?? 0),
                'cost' => (int) round((float) ($text['cost'] ?? 0) + (float) ($wa['cost'] ?? 0)),
            ]];
        })->all();
    }

    /**
     * Whether a job may claim this batch of one message's queued Deliveries: not while its Campaign is paused, when
     * they stay queued for resume(); nor once it ended, when they are skipped. Call it under the batch's row locks.
     *
     * @param  Collection<int, SmsDelivery>|Collection<int, PushDelivery>|Collection<int, WhatsappDelivery>  $deliveries
     */
    public static function claimable(SmsMessage|PushMessage|WhatsappMessage $message, Collection $deliveries): bool
    {
        if ($message->cancelled_at !== null) {
            $deliveries->toQuery()->update(['status' => 'skipped', 'skip_reason' => SkipReason::Cancelled->value]);

            return false;
        }

        return $message->paused_at === null;
    }

    private static function channel(SmsText|BroadcastSms|OutgoingPush|WhatsappText $message): MessageChannel
    {
        return match (true) {
            $message instanceof SmsText, $message instanceof BroadcastSms => MessageChannel::Sms,
            $message instanceof OutgoingPush => MessageChannel::Push,
            $message instanceof WhatsappText => MessageChannel::Whatsapp,
        };
    }
}
