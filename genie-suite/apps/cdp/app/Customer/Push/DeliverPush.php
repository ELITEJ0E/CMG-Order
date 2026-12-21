<?php

namespace App\Customer\Push;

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
use App\Messaging\PushText;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Tenants\TenantDirectory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one batch of a Broadcast's push Deliveries, as its Tenant (slice 9c). As DeliverSms does: consent is read
 * now; rows are claimed before the providers are called, so a job that runs twice never sends one twice; the quiet
 * hours hold the batch; and the frequency cap, over SMS and push together, skips a Member who has had it (D13).
 *
 * A Member the push cannot reach gets the Broadcast's SMS instead, when it has one (D11): the Tenant has no mobile app,
 * the Member has no push consent or no active phone, or every phone refused it. A capped Member gets nothing. Phones
 * whose provider did not answer are tried again later; a Member none of whose phones took it by the last try fails.
 */
final class DeliverPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** Skips after which the Member is handed to the send's next channel (ADR-046). */
    private const array FALLS_BACK = [SkipReason::NoMobileApp, SkipReason::NoConsent, SkipReason::NoDevice];

    /**
     * @param  list<int>  $deliveryIds  at most PushGateways::BATCH
     */
    public function __construct(public readonly int $tenantId, public readonly array $deliveryIds)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    /**
     * Seconds between attempts while a provider does not answer: about 1 hour 20 minutes in all, as for SMS.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300, 900, 3600];
    }

    public function handle(PushGateways $gateways, PushDevices $devices, MessagingSettings $settings, TenantDirectory $directory, MessageFills $fills): void
    {
        CurrentTenant::run($this->tenantId, function () use ($gateways, $devices, $settings, $directory, $fills): void {
            $rules = $settings->rules();
            $sendable = $rules->nextSendableAt(now());

            // Held rather than released, so waiting out the night spends none of the job's tries.
            if ($sendable->isFuture()) {
                PushDelivery::query()->whereKey($this->deliveryIds)->where('status', PushDeliveryStatus::Queued->value)
                    ->update(['held_until' => $sendable]);

                return;
            }

            $hasApp = $directory->find($this->tenantId)?->isEntitledTo(Entitlement::MobileApp) ?? false;
            [$claimed, $phones] = $this->claim($rules, $devices, $hasApp);

            if ($claimed->isEmpty()) {
                return;
            }

            $message = $claimed->first()->message;
            $values = $fills->values($message->blankFills(), $message->offer_issue_id, $claimed->map(fn (PushDelivery $delivery): Member => $delivery->member)->all());
            // One request a distinct push: one for the whole batch when it has no blanks (K2c).
            $byPush = [];

            foreach ($claimed as $delivery) {
                $own = $values[$delivery->member_id] ?? [];
                $push = new PushText(MessageFills::fill($message->title, $own), MessageFills::fill($message->body, $own));
                $key = $push->title."\0".$push->body;
                $byPush[$key]['push'] = $push;

                foreach ($phones->get($delivery->member_id, []) as $device) {
                    $byPush[$key]['targets']['device:'.$device->id] = PushTarget::of($device);
                }
            }

            $outcomes = [];

            foreach ($byPush as $group) {
                if (($group['targets'] ?? []) !== []) {
                    $outcomes += $gateways->send($group['push'], $message->link()->data($this->tenantId), $group['targets']);
                }
            }
            $devices->rejected(PushDeliveries::rejectedDevices($outcomes));
            $this->record($claimed, $phones, $outcomes);
        });
    }

    /**
     * Marks this batch's queued Deliveries as sending, and skips those the push cannot reach or the cap holds back,
     * queuing the Broadcast's SMS for the first, in one transaction.
     *
     * @return array{0: Collection<int, PushDelivery>, 1: \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, PushDevice>>} the Deliveries to send, and each one's active phones
     */
    private function claim(MessagingRules $rules, PushDevices $devices, bool $hasApp): array
    {
        $next = new NextChannel;

        $claimed = CustomerDatabase::transaction(function () use ($rules, $devices, $hasApp, $next): array {
            $deliveries = PushDelivery::query()
                ->whereKey($this->deliveryIds)
                ->where('status', PushDeliveryStatus::Queued->value)
                ->lockForUpdate()
                ->with(['message', 'member'])
                ->get();

            // Its Campaign paused or ended (K2e).
            if ($deliveries->isEmpty() || ! BroadcastMessages::claimable($deliveries->first()->message, $deliveries)) {
                return [new Collection, collect()];
            }

            $skips = [];
            $phones = collect();

            if (! $hasApp) {
                $skips[SkipReason::NoMobileApp->value] = $deliveries;
                $toSend = new Collection;
            } else {
                $memberIds = $deliveries->pluck('member_id')->all();
                $consenting = Member::grantedChannels($memberIds)
                    ->filter(fn (array $channels): bool => in_array(Channel::Push, $channels, true));
                // A Member deleted since the marts were built has no consent (slice 14).
                [$consented, $skips[SkipReason::NoConsent->value]] = $deliveries->partition(fn (PushDelivery $delivery): bool => $delivery->member !== null && $consenting->has($delivery->member_id));
                $phones = $devices->activeFor($consented->pluck('member_id')->all());
                [$reachable, $skips[SkipReason::NoDevice->value]] = $consented->partition(fn (PushDelivery $delivery): bool => $phones->has($delivery->member_id));
                $recent = MessageCap::recentCounts($reachable->pluck('member_id')->all(), $rules);
                [$toSend, $skips[SkipReason::Capped->value]] = $reachable->partition(fn (PushDelivery $delivery): bool => ($recent[$delivery->member_id] ?? 0) < $rules->capMessages);
            }

            $message = $deliveries->first()->message;

            foreach ($skips as $reason => $skipped) {
                if ($skipped->isEmpty()) {
                    continue;
                }

                $reason = SkipReason::from($reason);
                PushDelivery::query()->whereKey($skipped->modelKeys())->update([
                    'status' => PushDeliveryStatus::Skipped->value,
                    'skip_reason' => $reason->value,
                    // Handed on to the send's next channel, whichever it is (ADR-046).
                    'fallback_sms' => in_array($reason, self::FALLS_BACK, true) && $next->hand($message, $skipped->pluck('member_id')->all()),
                ]);
            }

            if ($toSend->isNotEmpty()) {
                $claimedAt = now();
                PushDelivery::query()->whereKey($toSend->modelKeys())->update([
                    'status' => PushDeliveryStatus::Sending->value,
                    'claimed_at' => $claimedAt,
                ]);
                // The models as the rows are now, so that setting one back to queued later is a change to save.
                $toSend->each(fn (PushDelivery $delivery) => $delivery->forceFill(['status' => PushDeliveryStatus::Sending, 'claimed_at' => $claimedAt])->syncOriginal());
            }

            return [$toSend->values(), $phones];
        });

        $next->dispatch($this->tenantId);

        return $claimed;
    }

    /**
     * Records what the providers said for each Member: sent when any phone took it; tried again later when a provider
     * did not answer for a phone and none took it; failed, falling back to SMS, when every phone refused it or the
     * last try is spent.
     *
     * @param  Collection<int, PushDelivery>  $claimed
     * @param  \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, PushDevice>>  $phones
     * @param  array<string, PushOutcome>  $outcomes
     */
    private function record(Collection $claimed, \Illuminate\Support\Collection $phones, array $outcomes): void
    {
        $lastTry = $this->attempts() >= $this->tries;
        $next = new NextChannel;
        $retry = false;

        CustomerDatabase::transaction(function () use ($claimed, $phones, $outcomes, $lastTry, $next, &$retry): void {
            $at = now();
            $failedMembers = [];
            $message = $claimed->first()->message;
            $handsOn = $message->next_channel !== null && $message->broadcast_id !== null;

            foreach ($claimed as $delivery) {
                $mine = $phones->get($delivery->member_id, collect())
                    ->map(fn (PushDevice $device): PushOutcome => $outcomes['device:'.$device->id] ?? PushOutcome::refused('No provider answered for this phone.'));
                $accepted = $mine->filter(fn (PushOutcome $outcome): bool => $outcome->isAccepted())->count();
                $unavailable = $mine->filter(fn (PushOutcome $outcome): bool => $outcome->kind === PushOutcomeKind::Unavailable);

                if ($accepted > 0) {
                    $delivery->forceFill(['status' => PushDeliveryStatus::Sent, 'devices' => $mine->count(), 'accepted' => $accepted, 'sent_at' => $at])->save();

                    continue;
                }

                if ($unavailable->isNotEmpty() && ! $lastTry) {
                    $delivery->forceFill(['status' => PushDeliveryStatus::Queued, 'claimed_at' => null])->save();
                    $retry = true;

                    continue;
                }

                $delivery->forceFill([
                    'status' => PushDeliveryStatus::Failed,
                    'devices' => $mine->count(),
                    'accepted' => 0,
                    'failure' => mb_substr((string) ($mine->first()?->failure ?? 'No phone to send to.'), 0, 200),
                    'failed_at' => $at,
                    'fallback_sms' => $handsOn,
                ])->save();
                $failedMembers[] = $delivery->member_id;
            }

            $next->hand($message, $failedMembers);
        });

        $next->dispatch($this->tenantId);

        if ($retry) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 3600);
        }
    }
}
