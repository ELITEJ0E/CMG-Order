<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerDatabase;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Messaging\BroadcastSms;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Messaging\OptOutLink;
use App\Messaging\SmsText;
use Illuminate\Support\Carbon;

/**
 * The Customer API's SMS for the rest of the CDP (slice 9, D9): Broadcasting hands it Member IDs and a text, and it
 * sends to those who consent when their job runs. Phone numbers never leave the Customer API.
 */
final readonly class SmsDeliveries
{
    public function __construct(private SmsGateways $gateways) {}

    /**
     * Queues one Broadcast's text for each Member, by SMS alone. Calling it again for the same Broadcast queues no
     * Member twice.
     *
     * @param  list<string>  $memberIds
     * @return int the Deliveries queued
     */
    public function broadcast(int $broadcastId, SmsText|BroadcastSms $text, array $memberIds): int
    {
        return app(BroadcastMessages::class)->send($broadcastId, [$text], $memberIds);
    }

    /**
     * A Broadcast's SMS, made once, queuing no one yet. `$next` is the channel its unreachable Members are handed to
     * (ADR-046).
     */
    public function prepare(int $broadcastId, BroadcastSms $sms, ?MessageChannel $next): SmsMessage
    {
        return SmsMessage::query()->firstOrCreate(['broadcast_id' => $broadcastId], [
            'text' => $sms->text->text,
            'encoding' => $sms->text->encoding,
            'no_app_text' => $sms->noApp?->text,
            'fills' => $sms->fills === [] ? null : array_map(fn (Fill $fill): array => $fill->toArray(), $sms->fills),
            'offer_issue_id' => $sms->offerIssueId,
            'next_channel' => $next,
            'created_at' => now(),
        ]);
    }

    /**
     * Queues the message for the Members it does not have yet. Call it inside a transaction, and dispatch what it
     * returns once that commits. An ID the Customer API has no Member for is left out.
     *
     * @param  list<string>  $memberIds
     * @return list<int> the Deliveries queued, to dispatch
     */
    public static function queue(SmsMessage $message, array $memberIds): array
    {
        $ids = [];
        $now = now();

        foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
            $already = SmsDelivery::query()->where('sms_message_id', $message->id)->whereIn('member_id', $chunk)->pluck('member_id')->all();
            $new = Member::withTrashed()->whereIn('id', array_values(array_diff($chunk, $already)))->pluck('id')->all();

            SmsDelivery::query()->insert(array_map(fn (string $memberId): array => [
                'tenant_id' => $message->tenant_id,
                'sms_message_id' => $message->id,
                'member_id' => $memberId,
                'status' => SmsDeliveryStatus::Queued->value,
                'queued_at' => $now,
            ], $new));

            array_push($ids, ...SmsDelivery::query()->where('sms_message_id', $message->id)->whereIn('member_id', $new)->orderBy('id')->pluck('id')->all());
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
        foreach (array_chunk($deliveryIds, SmsGateways::BATCH) as $chunk) {
            DeliverSms::dispatch($tenantId, $chunk);
        }
    }

    /**
     * What one SMS part costs, in sen, at the gateway tried first, for a Broadcast's estimate before it is sent
     * (slice 10b, D8). Null with no gateway.
     */
    public function ratePerPart(): ?float
    {
        $rate = $this->gateways->ratePerPart();

        return $rate === null ? null : (float) $rate;
    }

    /**
     * Sends a test to a Test Phone, now (TestSends limits how often), with the opt-out link every marketing SMS has
     * (slice 9d): the Member's own when a Member has the phone, else a sample. Nothing about the phone is kept but its
     * last digits.
     *
     * @param  string  $phone  normalised
     * @param  string|null  $optOutCode  the Member's who has the phone
     *
     * @throws TestNotSent when no gateway accepted it
     */
    public function test(string $phone, SmsText $text, int $userId, ?string $optOutCode = null): void
    {
        // The message keeps staff's text, as a Broadcast's does.
        $sending = $optOutCode === null ? SmsText::of($text->text.OptOutLink::sample()) : OptOutLink::append($text, $optOutCode);

        $delivery = CustomerDatabase::transaction(function () use ($phone, $text, $userId): SmsDelivery {
            $message = SmsMessage::query()->create(['test_by' => $userId, 'text' => $text->text, 'encoding' => $text->encoding, 'created_at' => now()]);

            return $message->deliveries()->create([
                'sent_to' => MalaysianPhone::mask($phone),
                'status' => SmsDeliveryStatus::Sending,
                'queued_at' => now(),
                'claimed_at' => now(),
            ]);
        });

        try {
            $sent = $this->gateways->send(['test' => new OutgoingSms($phone, $sending)]);
        } catch (NoGatewayAvailable $exception) {
            $delivery->forceFill(['status' => SmsDeliveryStatus::Failed, 'failure' => $exception->getMessage(), 'failed_at' => now()])->save();

            throw new TestNotSent($exception->getMessage());
        }

        $outcome = $sent->outcomes['test'] ?? SmsOutcome::refused('The gateway returned nothing for this number.');
        self::record($delivery, $sent, $outcome, $sending);

        if (! $outcome->isAccepted()) {
            throw new TestNotSent((string) $outcome->failure);
        }
    }

    /**
     * Each Broadcast's Deliveries by status, and what the sent ones cost in sen.
     *
     * @param  list<int>  $broadcastIds
     * @return array<int, array{queued: int, sent: int, delivered: int, failed: int, skipped: int, capped: int, cost: string}>
     */
    public function summaries(array $broadcastIds): array
    {
        $rows = SmsDelivery::query()
            ->join('sms_messages', 'sms_messages.id', '=', 'sms_deliveries.sms_message_id')
            ->whereIn('sms_messages.broadcast_id', $broadcastIds)
            ->groupBy('sms_messages.broadcast_id', 'sms_deliveries.status', 'sms_deliveries.skip_reason')
            ->selectRaw('sms_messages.broadcast_id, sms_deliveries.status, sms_deliveries.skip_reason, count(*) as deliveries, coalesce(sum(sms_deliveries.parts * sms_deliveries.rate), 0) as cost')
            ->toBase()
            ->get()
            ->groupBy('broadcast_id');

        return collect($broadcastIds)->mapWithKeys(function (int $id) use ($rows): array {
            $broadcastRows = collect($rows->get($id, []));
            $count = fn (SmsDeliveryStatus ...$statuses): int => (int) $broadcastRows
                ->filter(fn ($row): bool => in_array($row->status, array_map(fn (SmsDeliveryStatus $status): string => $status->value, $statuses), true))
                ->sum('deliveries');
            $capped = (int) $broadcastRows->where('skip_reason', SkipReason::Capped->value)->sum('deliveries');

            return [$id => [
                // Claimed by a job but not yet answered counts as queued: it has not been sent as far as anyone knows.
                'queued' => $count(SmsDeliveryStatus::Queued, SmsDeliveryStatus::Sending),
                'sent' => $count(SmsDeliveryStatus::Sent),
                'delivered' => $count(SmsDeliveryStatus::Delivered),
                'failed' => $count(SmsDeliveryStatus::Failed),
                // Skipped for want of consent; those over the frequency cap are counted apart (slice 10, D10).
                'skipped' => $count(SmsDeliveryStatus::Skipped) - $capped,
                'capped' => $capped,
                'cost' => number_format((float) $broadcastRows->sum(fn ($row): float => (float) $row->cost), 2, '.', ''),
            ]];
        })->all();
    }

    /**
     * Records what a gateway said about one Delivery.
     */
    public static function record(SmsDelivery $delivery, SmsSent $sent, SmsOutcome $outcome, SmsText $text, ?Carbon $at = null): void
    {
        $at ??= now();

        $delivery->forceFill($outcome->isAccepted()
            ? ['status' => SmsDeliveryStatus::Sent, 'gateway' => $sent->gateway, 'provider_message_id' => $outcome->messageId, 'parts' => $text->parts(), 'rate' => $sent->ratePerPart, 'sent_at' => $at]
            : ['status' => SmsDeliveryStatus::Failed, 'gateway' => $sent->gateway, 'failure' => mb_substr((string) $outcome->failure, 0, 200), 'failed_at' => $at]
        )->save();
    }
}
