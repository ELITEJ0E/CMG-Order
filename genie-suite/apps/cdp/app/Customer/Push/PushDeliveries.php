<?php

namespace App\Customer\Push;

use App\Customer\CustomerDatabase;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\TestNotSent;
use App\Customer\Offers\Offer;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Messaging\PushText;
use App\Messaging\SmsText;

/**
 * The Customer API's push for the rest of the CDP (slice 9c, D5): Broadcasting hands it Member IDs, the push and
 * where it leads, and it sends to those who consent and have an active phone when their job runs. A Broadcast that
 * falls back to SMS hands its SMS too, sent to the Members the push cannot reach (D11).
 */
final readonly class PushDeliveries
{
    public function __construct(private PushGateways $gateways, private PushDevices $devices, private SmsDeliveries $sms) {}

    /**
     * Queues one Broadcast's push for each Member, and its SMS for those the push cannot reach when it has one.
     * Calling it again for the same Broadcast queues no Member twice.
     *
     * @param  Offer|null  $offer  the offer it carries, which tapping it opens (D15)
     * @param  list<string>  $memberIds
     * @param  SmsText|null  $fallback  the SMS for Members the push cannot reach, or null for none
     * @return int the Deliveries queued
     */
    public function broadcast(int $broadcastId, PushText $push, ?Offer $offer, array $memberIds, ?SmsText $fallback): int
    {
        $outgoing = new OutgoingPush($push, PushLink::to($offer));

        return app(BroadcastMessages::class)->send($broadcastId, $fallback === null ? [$outgoing] : [$outgoing, $fallback], $memberIds);
    }

    /**
     * A Broadcast's push, made once, queuing no one yet. `$next` is the channel its unreachable Members are handed to
     * (ADR-046).
     */
    public function prepare(int $broadcastId, OutgoingPush $outgoing, ?MessageChannel $next): PushMessage
    {
        return PushMessage::query()->firstOrCreate(['broadcast_id' => $broadcastId], [
            'title' => $outgoing->push->title,
            'body' => $outgoing->push->body,
            'opens' => $outgoing->link->opens,
            'voucher_id' => $outgoing->link->voucherId,
            'fills' => $outgoing->fills === [] ? null : array_map(fn (Fill $fill): array => $fill->toArray(), $outgoing->fills),
            'offer_issue_id' => $outgoing->offerIssueId,
            'next_channel' => $next,
            'created_at' => now(),
        ]);
    }

    /**
     * Queues the push for the Members it does not have yet. Call it inside a transaction, and dispatch what it
     * returns once that commits. An ID the Customer API has no Member for is left out.
     *
     * @param  list<string>  $memberIds
     * @return list<int> the Deliveries queued, to dispatch
     */
    public static function queue(PushMessage $message, array $memberIds): array
    {
        $ids = [];
        $now = now();

        foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
            $already = PushDelivery::query()->where('push_message_id', $message->id)->whereIn('member_id', $chunk)->pluck('member_id')->all();
            $new = Member::withTrashed()->whereIn('id', array_values(array_diff($chunk, $already)))->pluck('id')->all();

            PushDelivery::query()->insert(array_map(fn (string $memberId): array => [
                'tenant_id' => $message->tenant_id,
                'push_message_id' => $message->id,
                'member_id' => $memberId,
                'status' => PushDeliveryStatus::Queued->value,
                'queued_at' => $now,
            ], $new));

            array_push($ids, ...PushDelivery::query()->where('push_message_id', $message->id)->whereIn('member_id', $new)->orderBy('id')->pluck('id')->all());
        }

        return $ids;
    }

    /**
     * Sends the Deliveries queue() queued, once its transaction has committed.
     *
     * @param  list<int>  $deliveryIds
     */
    public static function dispatch(int $tenantId, array $deliveryIds): void
    {
        foreach (array_chunk($deliveryIds, PushGateways::BATCH) as $chunk) {
            DeliverPush::dispatch($tenantId, $chunk);
        }
    }

    /**
     * Sends a test to the active phones of the Member with a Test Phone, now (D16; K2e). Tests skip consent and the Messaging Rules, and keep
     * only the last digits of the account's phone.
     *
     * @return int the phones a provider accepted it for
     *
     * @throws TestNotSent when the account has no active phone, or none accepted it
     */
    public function test(Member $account, PushText $push, PushLink $link, int $userId): int
    {
        $devices = $this->devices->activeFor([$account->id])->get($account->id, collect());

        [$message, $delivery] = CustomerDatabase::transaction(function () use ($account, $push, $link, $userId, $devices): array {
            $message = PushMessage::query()->create([
                'test_by' => $userId,
                'title' => $push->title,
                'body' => $push->body,
                'opens' => $link->opens,
                'voucher_id' => $link->voucherId,
                'created_at' => now(),
            ]);

            return [$message, $message->deliveries()->create([
                'sent_to' => MalaysianPhone::mask($account->phone),
                'status' => $devices->isEmpty() ? PushDeliveryStatus::Skipped : PushDeliveryStatus::Sending,
                'skip_reason' => $devices->isEmpty() ? SkipReason::NoDevice : null,
                'devices' => $devices->count(),
                'queued_at' => now(),
                'claimed_at' => now(),
            ])];
        });

        if ($devices->isEmpty()) {
            throw new TestNotSent(__('The Member with this phone has not signed in to the app.'));
        }

        $targets = $devices->mapWithKeys(fn (PushDevice $device): array => ['device:'.$device->id => PushTarget::of($device)])->all();
        $outcomes = $this->gateways->send($push, $link->data($message->tenant_id), $targets);
        $this->devices->rejected(self::rejectedDevices($outcomes));
        $accepted = count(array_filter($outcomes, fn (PushOutcome $outcome): bool => $outcome->isAccepted()));
        $failure = $accepted > 0 ? null : (collect($outcomes)->first()?->failure ?? 'No provider answered.');

        $delivery->forceFill($accepted > 0
            ? ['status' => PushDeliveryStatus::Sent, 'accepted' => $accepted, 'sent_at' => now()]
            : ['status' => PushDeliveryStatus::Failed, 'accepted' => 0, 'failure' => mb_substr((string) $failure, 0, 200), 'failed_at' => now()]
        )->save();

        if ($accepted === 0) {
            throw new TestNotSent((string) $failure);
        }

        return $accepted;
    }

    /**
     * The push a Broadcast sent, as it went out, or null when it sent none.
     */
    public function sent(int $broadcastId): ?PushText
    {
        return PushMessage::query()->where('broadcast_id', $broadcastId)->first()?->push();
    }

    /**
     * Each Broadcast's push Deliveries by status (D19).
     *
     * @param  list<int>  $broadcastIds
     * @return array<int, array{queued: int, sent: int, failed: int, skipped: int, capped: int, fallback: int}|null> null for a Broadcast with no push
     */
    public function summaries(array $broadcastIds): array
    {
        $messages = PushMessage::query()->whereIn('broadcast_id', $broadcastIds)->pluck('id', 'broadcast_id');
        $rows = PushDelivery::query()
            ->whereIn('push_message_id', $messages->values()->all())
            ->groupBy('push_message_id', 'status', 'skip_reason')
            ->selectRaw('push_message_id, status, skip_reason, count(*) as deliveries, count(*) filter (where fallback_sms) as fallback')
            ->toBase()
            ->get()
            ->groupBy('push_message_id');

        return collect($broadcastIds)->mapWithKeys(function (int $id) use ($messages, $rows): array {
            if (! $messages->has($id)) {
                return [$id => null];
            }

            $messageRows = collect($rows->get($messages[$id], []));
            $count = fn (PushDeliveryStatus ...$statuses): int => (int) $messageRows
                ->filter(fn ($row): bool => in_array($row->status, array_map(fn (PushDeliveryStatus $status): string => $status->value, $statuses), true))
                ->sum('deliveries');
            $capped = (int) $messageRows->where('skip_reason', SkipReason::Capped->value)->sum('deliveries');

            return [$id => [
                'queued' => $count(PushDeliveryStatus::Queued, PushDeliveryStatus::Sending),
                'sent' => $count(PushDeliveryStatus::Sent),
                'failed' => $count(PushDeliveryStatus::Failed),
                'skipped' => $count(PushDeliveryStatus::Skipped) - $capped,
                'capped' => $capped,
                'fallback' => (int) $messageRows->sum('fallback'),
            ]];
        })->all();
    }

    /**
     * The phones whose tokens a provider said are no longer valid, from outcomes keyed `device:{id}`.
     *
     * @param  array<string, PushOutcome>  $outcomes
     * @return list<int>
     */
    public static function rejectedDevices(array $outcomes): array
    {
        return array_values(array_map(
            fn (string $key): int => (int) substr($key, strlen('device:')),
            array_keys(array_filter($outcomes, fn (PushOutcome $outcome): bool => $outcome->kind === PushOutcomeKind::Rejected)),
        ));
    }
}
