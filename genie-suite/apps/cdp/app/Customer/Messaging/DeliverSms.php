<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Push\PushDevices;
use App\Messaging\OptOutLink;
use App\Messaging\SmsText;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one batch of a Broadcast's Deliveries, as its Tenant (slice 9), each ending with its Member's opt-out link
 * (slice 9d). Consent is read now, not when the Segment was
 * built: a Member who withdrew it since is skipped (B3). Rows are claimed before the gateway is called, so a job that
 * runs twice, or dies mid-send, never sends one twice; when no gateway takes the batch, the rows go back to the
 * queue and the job tries again later. Rows a dead job left claimed are failed by sms:fail-stuck.
 *
 * The Tenant's Messaging Rules are kept here too (slice 10, D10), the one gate every marketing SMS passes: inside the
 * quiet hours the batch is held until they end, when sms:release-held queues it again, and a Member who has had the
 * frequency cap's messages, SMS and push together (slice 9c, D13), is skipped as capped.
 */
final class DeliverSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /**
     * @param  list<int>  $deliveryIds  at most SmsGateways::BATCH
     */
    public function __construct(public readonly int $tenantId, public readonly array $deliveryIds)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    /**
     * Seconds between attempts while every gateway is down: about 1 hour 20 minutes in all.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300, 900, 3600];
    }

    public function handle(SmsGateways $gateways, MessagingSettings $settings, MessageFills $fills, PushDevices $devices): void
    {
        CurrentTenant::run($this->tenantId, function () use ($gateways, $settings, $fills, $devices): void {
            $rules = $settings->rules();
            $sendable = $rules->nextSendableAt(now());

            // Held rather than released, so waiting out the night spends none of the job's tries.
            if ($sendable->isFuture()) {
                SmsDelivery::query()->whereKey($this->deliveryIds)->where('status', SmsDeliveryStatus::Queued->value)
                    ->update(['held_until' => $sendable]);

                return;
            }

            $next = new NextChannel;
            $claimed = $this->claim($rules, $next);
            $next->dispatch($this->tenantId);

            if ($claimed->isEmpty()) {
                return;
            }

            $messages = $this->texts($claimed, $fills, $devices);

            try {
                $sent = $gateways->send($messages);
            } catch (NoGatewayAvailable $exception) {
                SmsDelivery::query()->whereKey($claimed->modelKeys())->update(['status' => SmsDeliveryStatus::Queued->value]);

                if ($this->attempts() < $this->tries) {
                    $this->release($this->backoff()[$this->attempts() - 1] ?? 3600);

                    return;
                }

                SmsDelivery::query()->whereKey($claimed->modelKeys())
                    ->update(['status' => SmsDeliveryStatus::Failed->value, 'failure' => $exception->getMessage(), 'failed_at' => now()]);

                return;
            }

            $at = now();

            foreach ($claimed as $delivery) {
                $key = (string) $delivery->id;

                SmsDeliveries::record($delivery, $sent, $sent->outcomes[$key] ?? SmsOutcome::refused('The gateway returned nothing for this number.'), $messages[$key]->text, $at);
            }
        });
    }

    /**
     * Each Member's SMS, all sent in one request: staff's text, or the one for Members without the Mobile App when
     * there is one (K2c), each blank filled with the Member's value, then the Member's own opt-out link (slice 9d, D6).
     *
     * @param  Collection<int, SmsDelivery>  $claimed
     * @return array<string, OutgoingSms> by Delivery ID
     */
    private function texts(Collection $claimed, MessageFills $fills, PushDevices $devices): array
    {
        $message = $claimed->first()->message;
        $members = $claimed->map(fn (SmsDelivery $delivery): Member => $delivery->member)->all();
        $values = $fills->values($message->blankFills(), $message->offer_issue_id, $members, english: true);
        $withApp = $message->no_app_text === null ? [] : $devices->counts(array_map(fn (Member $member): string => $member->id, $members));

        return $claimed->mapWithKeys(function (SmsDelivery $delivery) use ($message, $values, $withApp): array {
            $member = $delivery->member;
            $text = $message->no_app_text !== null && ! isset($withApp[$member->id]) ? $message->no_app_text : $message->text;
            $text = SmsText::of(MessageFills::fill($text, $values[$member->id] ?? []));

            return [(string) $delivery->id => new OutgoingSms($member->phone, OptOutLink::append($text, $member->opt_out_code))];
        })->all();
    }

    /**
     * Marks this batch's queued Deliveries as sending, and skips those without SMS consent and those over the
     * frequency cap, in one transaction.
     *
     * @return Collection<int, SmsDelivery> the Deliveries to send
     */
    private function claim(MessagingRules $rules, NextChannel $next): Collection
    {
        return CustomerDatabase::transaction(function () use ($rules, $next) {
            $deliveries = SmsDelivery::query()
                ->whereKey($this->deliveryIds)
                ->where('status', SmsDeliveryStatus::Queued->value)
                ->lockForUpdate()
                ->with(['message', 'member'])
                ->get();

            // Its Campaign paused or ended (K2e).
            if ($deliveries->isEmpty() || ! BroadcastMessages::claimable($deliveries->first()->message, $deliveries)) {
                return new Collection;
            }

            $memberIds = $deliveries->pluck('member_id')->all();
            $consenting = Member::grantedChannels($memberIds)
                ->filter(fn (array $channels): bool => in_array(Channel::Sms, $channels, true));
            // A Member deleted since the marts were built has no phone to send to, and no consent (slice 14).
            [$consented, $noConsent] = $deliveries->partition(fn (SmsDelivery $delivery): bool => $delivery->member !== null && $consenting->has($delivery->member_id));
            $recent = MessageCap::recentCounts($consented->pluck('member_id')->all(), $rules);
            [$toSend, $capped] = $consented->partition(fn (SmsDelivery $delivery): bool => ($recent[$delivery->member_id] ?? 0) < $rules->capMessages);

            foreach ([[SkipReason::NoConsent, $noConsent], [SkipReason::Capped, $capped]] as [$reason, $skipped]) {
                if ($skipped->isNotEmpty()) {
                    SmsDelivery::query()->whereKey($skipped->modelKeys())->update(['status' => SmsDeliveryStatus::Skipped->value, 'skip_reason' => $reason->value]);
                }
            }

            // Without SMS consent, the Member is handed to the send's next channel (ADR-046); over the cap, not.
            if ($noConsent->isNotEmpty()) {
                $next->hand($deliveries->first()->message, $noConsent->pluck('member_id')->all());
            }

            if ($toSend->isNotEmpty()) {
                SmsDelivery::query()->whereKey($toSend->modelKeys())->update(['status' => SmsDeliveryStatus::Sending->value, 'claimed_at' => now()]);
            }

            return $toSend->values();
        });
    }
}
