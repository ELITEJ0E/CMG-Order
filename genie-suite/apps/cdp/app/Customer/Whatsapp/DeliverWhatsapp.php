<?php

namespace App\Customer\Whatsapp;

use App\Customer\CustomerDatabase;
use App\Customer\Members\Channel;
use App\Customer\Members\Member;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\MessageCap;
use App\Customer\Messaging\MessageFills;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\NextChannel;
use App\Customer\Messaging\SkipReason;
use App\Messaging\GatewayUnavailable;
use App\Messaging\Whatsapp\OutgoingWhatsapp;
use App\Messaging\Whatsapp\WhatsappFailure;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Messaging\Whatsapp\WhatsappOutcome;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Sends one batch of a Broadcast's WhatsApp Deliveries, as its Tenant (K2b), the way DeliverSms sends SMS: consent read
 * now, the quiet hours and the frequency cap kept, and each row claimed before the provider is called, so none is
 * sent twice. A Member without WhatsApp consent, or whose number Meta says is not on WhatsApp, is handed to the send's
 * next channel (ADR-046).
 *
 * Meta also limits how many Members a Tenant's account may message in any 24 hours. What this batch would take past
 * that waits, queued, until the oldest message counted ages out, when whatsapp:release-held queues it again: a large
 * send goes out over days.
 */
final class DeliverWhatsapp implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /**
     * @param  list<int>  $deliveryIds  at most WhatsappDeliveries::BATCH
     */
    public function __construct(public readonly int $tenantId, public readonly array $deliveryIds)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    /**
     * Seconds between attempts while the provider is down: about 1 hour 20 minutes in all.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300, 900, 3600];
    }

    public function handle(WhatsappGateway $gateway, MessageFills $fills, MessagingSettings $settings): void
    {
        CurrentTenant::run($this->tenantId, function () use ($gateway, $fills, $settings): void {
            $rules = $settings->rules();
            $sendable = $rules->nextSendableAt(now());

            // Held rather than released, so waiting out the night spends none of the job's tries.
            if ($sendable->isFuture()) {
                WhatsappDelivery::query()->whereKey($this->deliveryIds)->where('status', WhatsappDeliveryStatus::Queued->value)
                    ->update(['held_until' => $sendable]);

                return;
            }

            $next = new NextChannel;
            $claimed = $this->claim($rules, $gateway->dailyLimit($this->tenantId), $next);
            $next->dispatch($this->tenantId);

            if ($claimed->isEmpty()) {
                return;
            }

            $message = $claimed->first()->message;
            $values = $fills->values($message->blankFills(), $message->offer_issue_id, $claimed->map(fn (WhatsappDelivery $delivery): Member => $delivery->member)->all());
            $content = $message->templateContent();
            $outgoing = $claimed->mapWithKeys(fn (WhatsappDelivery $delivery): array => [
                (string) $delivery->id => new OutgoingWhatsapp($delivery->member->phone, $message->template_name, $message->language, $content, $values[$delivery->member_id]),
            ])->all();

            try {
                // Recorded in the transaction the provider is called in, so a report the provider sends at once (the
                // fake's, dispatched after commit) finds its Delivery sent.
                $handed = CustomerDatabase::transaction(fn (): NextChannel => $this->record($claimed, $gateway, $gateway->send($this->tenantId, $outgoing)));
                $handed->dispatch($this->tenantId);
            } catch (GatewayUnavailable $exception) {
                WhatsappDelivery::query()->whereKey($claimed->modelKeys())->update(['status' => WhatsappDeliveryStatus::Queued->value]);

                if ($this->attempts() < $this->tries) {
                    $this->release($this->backoff()[$this->attempts() - 1] ?? 3600);

                    return;
                }

                WhatsappDelivery::query()->whereKey($claimed->modelKeys())->update([
                    'status' => WhatsappDeliveryStatus::Failed->value,
                    'failure' => mb_substr($exception->getMessage(), 0, 200),
                    'failed_at' => now(),
                ]);
            }
        });
    }

    /**
     * Marks this batch's queued Deliveries as sending: those without consent skipped and handed on, those over the
     * frequency cap skipped, and those past the account's daily limit left queued until it allows them, in one
     * transaction.
     *
     * @return Collection<int, WhatsappDelivery> the Deliveries to send
     */
    private function claim(MessagingRules $rules, int $dailyLimit, NextChannel $next): Collection
    {
        return CustomerDatabase::transaction(function () use ($rules, $dailyLimit, $next): Collection {
            // The account's limit is counted by one job at a time; taken before any Member's lock, as every WhatsApp
            // job takes them, so two never wait on each other.
            CustomerDatabase::lockFor('whatsapp-daily:'.$this->tenantId);

            $deliveries = WhatsappDelivery::query()
                ->whereKey($this->deliveryIds)
                ->where('status', WhatsappDeliveryStatus::Queued->value)
                ->lockForUpdate()
                ->with(['message', 'member'])
                ->orderBy('id')
                ->get();

            // Its Campaign paused or ended (K2e).
            if ($deliveries->isEmpty() || ! BroadcastMessages::claimable($deliveries->first()->message, $deliveries)) {
                return new Collection;
            }

            $consenting = Member::grantedChannels($deliveries->pluck('member_id')->all())
                ->filter(fn (array $channels): bool => in_array(Channel::Whatsapp, $channels, true));
            // A Member deleted since the marts were built has no phone to send to, and no consent (slice 14).
            [$consented, $noConsent] = $deliveries->partition(fn (WhatsappDelivery $delivery): bool => $delivery->member !== null && $consenting->has($delivery->member_id));
            $recent = MessageCap::recentCounts($consented->pluck('member_id')->all(), $rules);
            [$uncapped, $capped] = $consented->partition(fn (WhatsappDelivery $delivery): bool => ($recent[$delivery->member_id] ?? 0) < $rules->capMessages);
            [$toSend, $held, $heldUntil] = self::withinDailyLimit($uncapped, $dailyLimit);

            foreach ([[SkipReason::NoConsent, $noConsent], [SkipReason::Capped, $capped]] as [$reason, $skipped]) {
                if ($skipped->isNotEmpty()) {
                    WhatsappDelivery::query()->whereKey($skipped->modelKeys())->update([
                        'status' => WhatsappDeliveryStatus::Skipped->value,
                        'skip_reason' => $reason->value,
                        'held_until' => null,
                    ]);
                }
            }

            // Without WhatsApp consent, the Member is handed to the send's next channel (ADR-046); over the cap, not.
            if ($noConsent->isNotEmpty() && $next->hand($deliveries->first()->message, $noConsent->pluck('member_id')->all())) {
                WhatsappDelivery::query()->whereKey($noConsent->modelKeys())->update(['handed_on' => true]);
            }

            if ($held->isNotEmpty()) {
                WhatsappDelivery::query()->whereKey($held->modelKeys())->update(['held_until' => $heldUntil]);
            }

            if ($toSend->isNotEmpty()) {
                WhatsappDelivery::query()->whereKey($toSend->modelKeys())->update([
                    'status' => WhatsappDeliveryStatus::Sending->value,
                    'claimed_at' => now(),
                    'held_until' => null,
                ]);
            }

            return $toSend->values();
        });
    }

    /**
     * Splits the Deliveries into those the account's daily limit allows now and those it holds, with when to try those
     * again. A Member messaged in the last 24 hours takes no more of the limit.
     *
     * @param  Collection<int, WhatsappDelivery>  $deliveries
     * @return array{0: Collection<int, WhatsappDelivery>, 1: Collection<int, WhatsappDelivery>, 2: Carbon|null}
     */
    private static function withinDailyLimit(Collection $deliveries, int $limit): array
    {
        if ($deliveries->isEmpty()) {
            return [$deliveries, new Collection, null];
        }

        $since = now()->subDay();
        $counted = fn () => WhatsappDelivery::query()->where(fn ($query) => $query
            ->where('status', WhatsappDeliveryStatus::Sending->value)
            ->orWhere(fn ($query) => $query
                ->whereIn('status', [WhatsappDeliveryStatus::Sent->value, WhatsappDeliveryStatus::Delivered->value])
                ->where('sent_at', '>', $since)));
        $used = $counted()->distinct()->count('member_id');
        $already = array_flip($counted()->whereIn('member_id', $deliveries->pluck('member_id')->all())->distinct()->pluck('member_id')->all());
        $room = max(0, $limit - $used);
        $toSend = new Collection;
        $held = new Collection;

        foreach ($deliveries as $delivery) {
            if (isset($already[$delivery->member_id])) {
                $toSend->push($delivery);
            } elseif ($room > 0) {
                $toSend->push($delivery);
                $already[$delivery->member_id] = true;
                $room--;
            } else {
                $held->push($delivery);
            }
        }

        if ($held->isEmpty()) {
            return [$toSend, $held, null];
        }

        // Room opens as the oldest message counted turns 24 hours old. Those sending now, this batch's among them, have
        // no time yet: they go out now.
        $oldest = $counted()->whereNotNull('sent_at')->min('sent_at');

        return [$toSend, $held, ($oldest === null ? now() : Carbon::parse($oldest))->addDay()];
    }

    /**
     * Records what the provider said about each Delivery. A number Meta refused as not on WhatsApp is handed on: send
     * what the returned NextChannel holds once the transaction commits.
     *
     * @param  Collection<int, WhatsappDelivery>  $claimed
     * @param  array<string, WhatsappOutcome>  $outcomes
     */
    private function record(Collection $claimed, WhatsappGateway $gateway, array $outcomes): NextChannel
    {
        $next = new NextChannel;
        $at = now();
        $handOn = [];

        foreach ($claimed as $delivery) {
            $outcome = $outcomes[(string) $delivery->id] ?? WhatsappOutcome::refused(WhatsappFailure::Other, 'The provider returned nothing for this number.');

            if ($outcome->isAccepted()) {
                $delivery->forceFill([
                    'status' => WhatsappDeliveryStatus::Sent,
                    'gateway' => $gateway->name(),
                    'provider_message_id' => $outcome->messageId,
                    'rate' => $gateway->ratePerMessage(),
                    'sent_at' => $at,
                ])->save();

                continue;
            }

            $handedOn = $outcome->reason?->handsOn() === true;

            $delivery->forceFill([
                'status' => WhatsappDeliveryStatus::Failed,
                'gateway' => $gateway->name(),
                'failure_reason' => $outcome->reason,
                'failure' => $outcome->failure === null ? null : mb_substr($outcome->failure, 0, 200),
                'failed_at' => $at,
            ])->save();

            if ($handedOn) {
                $handOn[] = $delivery;
            }
        }

        if ($handOn !== [] && $next->hand($claimed->first()->message, array_map(fn (WhatsappDelivery $delivery): string => (string) $delivery->member_id, $handOn))) {
            WhatsappDelivery::query()->whereKey(array_map(fn (WhatsappDelivery $delivery): int => $delivery->id, $handOn))->update(['handed_on' => true]);
        }

        return $next;
    }
}
