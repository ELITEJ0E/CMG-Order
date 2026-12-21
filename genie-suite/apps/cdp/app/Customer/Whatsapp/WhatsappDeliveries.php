<?php

namespace App\Customer\Whatsapp;

use App\Customer\CustomerDatabase;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Messaging\SkipReason;
use App\Customer\Messaging\TestNotSent;
use App\Messaging\GatewayUnavailable;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\OutgoingWhatsapp;
use App\Messaging\Whatsapp\WhatsappFailure;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Messaging\Whatsapp\WhatsappOutcome;
use App\Messaging\Whatsapp\WhatsappText;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Customer API's WhatsApp for the rest of the CDP (K2b), as SmsDeliveries is its SMS: Broadcasting hands it a
 * Broadcast's template and fills, and Member IDs, and it sends to those who consent when their job runs.
 */
final readonly class WhatsappDeliveries
{
    /** Deliveries a job sends in one request. */
    public const int BATCH = 100;

    public function __construct(private WhatsappGateway $gateway) {}

    /**
     * A Broadcast's WhatsApp, made once, queuing no one yet. `$next` is the channel its unreachable Members are handed
     * to (ADR-046).
     */
    public function prepare(int $broadcastId, WhatsappText $text, ?MessageChannel $next): WhatsappMessage
    {
        return WhatsappMessage::query()->firstOrCreate(['broadcast_id' => $broadcastId], [
            'template_version_id' => $text->templateVersionId,
            'template_name' => $text->templateName,
            'language' => $text->language,
            'content' => $text->content->toArray(),
            'fills' => array_map(fn ($fill): array => $fill->toArray(), $text->fills),
            'offer_issue_id' => $text->offerIssueId,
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
    public static function queue(WhatsappMessage $message, array $memberIds): array
    {
        $ids = [];
        $now = now();

        foreach (array_chunk(array_values(array_unique($memberIds)), 1000) as $chunk) {
            $already = WhatsappDelivery::query()->where('whatsapp_message_id', $message->id)->whereIn('member_id', $chunk)->pluck('member_id')->all();
            $new = Member::withTrashed()->whereIn('id', array_values(array_diff($chunk, $already)))->pluck('id')->all();

            WhatsappDelivery::query()->insert(array_map(fn (string $memberId): array => [
                'tenant_id' => $message->tenant_id,
                'whatsapp_message_id' => $message->id,
                'member_id' => $memberId,
                'status' => WhatsappDeliveryStatus::Queued->value,
                'queued_at' => $now,
            ], $new));

            array_push($ids, ...WhatsappDelivery::query()->where('whatsapp_message_id', $message->id)->whereIn('member_id', $new)->orderBy('id')->pluck('id')->all());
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
        foreach (array_chunk($deliveryIds, self::BATCH) as $chunk) {
            DeliverWhatsapp::dispatch($tenantId, $chunk);
        }
    }

    /**
     * Sends a test of the template's approved version to a Test Phone, now (K2e; TestSends limits how often), its
     * blanks filled with the values given. Recorded as a Broadcast's is, by who sent it and the phone's last digits.
     *
     * @param  string  $phone  normalised
     * @param  array<string, string>  $values  by blank
     *
     * @throws TestNotSent when the provider is down or refused it
     */
    public function test(string $phone, WhatsappText $text, array $values, int $userId): void
    {
        [$message, $delivery] = CustomerDatabase::transaction(function () use ($phone, $text, $userId): array {
            $message = WhatsappMessage::query()->create([
                'test_by' => $userId,
                'template_version_id' => $text->templateVersionId,
                'template_name' => $text->templateName,
                'language' => $text->language,
                'content' => $text->content->toArray(),
                'fills' => array_map(fn ($fill): array => $fill->toArray(), $text->fills),
                'created_at' => now(),
            ]);

            return [$message, $message->deliveries()->create([
                'sent_to' => MalaysianPhone::mask($phone),
                'status' => WhatsappDeliveryStatus::Sending,
                'queued_at' => now(),
                'claimed_at' => now(),
            ])];
        });

        try {
            // Recorded in the transaction the provider is called in, as a Broadcast's, so a report that comes at once
            // finds it sent.
            $outcome = CustomerDatabase::transaction(function () use ($message, $delivery, $phone, $text, $values): WhatsappOutcome {
                $outcome = $this->gateway->send($message->tenant_id, ['test' => new OutgoingWhatsapp($phone, $text->templateName, $text->language, $text->content, $values)])['test']
                    ?? WhatsappOutcome::refused(WhatsappFailure::Other, 'The provider returned nothing for this number.');

                $delivery->forceFill($outcome->isAccepted()
                    ? ['status' => WhatsappDeliveryStatus::Sent, 'gateway' => $this->gateway->name(), 'provider_message_id' => $outcome->messageId, 'rate' => $this->gateway->ratePerMessage(), 'sent_at' => now()]
                    : ['status' => WhatsappDeliveryStatus::Failed, 'gateway' => $this->gateway->name(), 'failure_reason' => $outcome->reason, 'failure' => mb_substr((string) $outcome->failure, 0, 200), 'failed_at' => now()]
                )->save();

                return $outcome;
            });
        } catch (GatewayUnavailable $exception) {
            $delivery->forceFill(['status' => WhatsappDeliveryStatus::Failed, 'failure' => mb_substr($exception->getMessage(), 0, 200), 'failed_at' => now()])->save();

            throw new TestNotSent($exception->getMessage());
        }

        if (! $outcome->isAccepted()) {
            throw new TestNotSent((string) $outcome->failure);
        }
    }

    /**
     * Each Broadcast's WhatsApp Deliveries by status, why those that failed did, and what the delivered ones cost in
     * sen. Null for a Broadcast that sends none.
     *
     * @param  list<int>  $broadcastIds
     * @return array<int, array{queued: int, held: int, sent: int, delivered: int, failed: int, failures: array<string, int>, skipped: int, capped: int, handed_on: int, cost: string}|null>
     */
    public function summaries(array $broadcastIds): array
    {
        $messages = WhatsappMessage::query()->whereIn('broadcast_id', $broadcastIds)->pluck('id', 'broadcast_id');
        $rows = WhatsappDelivery::query()
            ->whereIn('whatsapp_message_id', $messages->values()->all())
            ->groupBy('whatsapp_message_id', 'status', 'skip_reason', 'failure_reason')
            ->selectRaw('whatsapp_message_id, status, skip_reason, failure_reason, count(*) as deliveries')
            ->selectRaw('count(*) filter (where held_until is not null) as held, count(*) filter (where handed_on) as handed_on')
            ->selectRaw("coalesce(sum(rate) filter (where status = 'delivered'), 0) as cost")
            ->toBase()
            ->get()
            ->groupBy('whatsapp_message_id');

        return collect($broadcastIds)->mapWithKeys(function (int $id) use ($messages, $rows): array {
            if (! $messages->has($id)) {
                return [$id => null];
            }

            $messageRows = collect($rows->get($messages[$id], []));
            $count = fn (WhatsappDeliveryStatus ...$statuses): int => (int) $messageRows
                ->filter(fn ($row): bool => in_array($row->status, array_map(fn (WhatsappDeliveryStatus $status): string => $status->value, $statuses), true))
                ->sum('deliveries');
            $capped = (int) $messageRows->where('skip_reason', SkipReason::Capped->value)->sum('deliveries');
            $failures = [];

            foreach (WhatsappFailure::cases() as $reason) {
                $failures[$reason->value] = (int) $messageRows->where('status', WhatsappDeliveryStatus::Failed->value)->where('failure_reason', $reason->value)->sum('deliveries');
            }

            return [$id => [
                'queued' => $count(WhatsappDeliveryStatus::Queued, WhatsappDeliveryStatus::Sending),
                // Waiting out the quiet hours or the account's daily limit: a large send spreads over days.
                'held' => (int) $messageRows->where('status', WhatsappDeliveryStatus::Queued->value)->sum('held'),
                'sent' => $count(WhatsappDeliveryStatus::Sent),
                'delivered' => $count(WhatsappDeliveryStatus::Delivered),
                'failed' => $count(WhatsappDeliveryStatus::Failed),
                'failures' => $failures,
                'skipped' => $count(WhatsappDeliveryStatus::Skipped) - $capped,
                'capped' => $capped,
                'handed_on' => (int) $messageRows->sum('handed_on'),
                'cost' => number_format((float) $messageRows->sum(fn ($row): float => (float) $row->cost), 2, '.', ''),
            ]];
        })->all();
    }

    /**
     * The Members whose WhatsApp failed in these Broadcasts (CP-27, v1.1 `campaign-page.js` View N Failed Members), a
     * test's left out: their Deliveries, selecting the Member ID. A Member may be in it more than once.
     *
     * @param  list<int>  $broadcastIds
     * @return Builder<WhatsappDelivery>
     */
    public static function failedMembers(array $broadcastIds): Builder
    {
        return WhatsappDelivery::query()
            ->select('member_id')
            ->where('status', WhatsappDeliveryStatus::Failed)
            ->whereNotNull('member_id')
            ->whereIn('whatsapp_message_id', WhatsappMessage::query()->select('id')->whereIn('broadcast_id', $broadcastIds)->whereNull('test_by'));
    }
}
