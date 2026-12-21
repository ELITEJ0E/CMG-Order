<?php

namespace App\Campaigns;

use App\Billing\PaymentCheck;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\Messaged;
use App\Customer\Offers\IssueSource;
use App\Segments\SegmentFacts;
use App\Tenancy\CurrentTenant;
use App\Warehouse\FactsAsOf;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends one Campaign's Broadcast whose time has come (slice 10b), as its Tenant: it freezes the Audience Snapshot,
 * gives the Campaign's offer to the Members new to the Campaign (D5), then sends the text staff reviewed (D9), the
 * offer first (slice 10, D6). Each step is recorded on the Broadcast or keyed by it, so a retry
 * resumes where the last try stopped and nothing is issued or sent twice. Whatever would refuse it is checked before
 * the Snapshot, so a refused Broadcast has sent nothing.
 */
final class SendBroadcast implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** The days in which a Campaign with the same goal having messaged a Member leaves them out (K2d). */
    public const int RECENT_DAYS = RecentOverlap::DAYS;

    /** Longer than every try and its backoff, so `broadcasts:dispatch` never queues a second while one waits. */
    public int $uniqueFor = 3 * 3600;

    public function __construct(public readonly int $tenantId, public readonly int $broadcastId) {}

    /**
     * Starts a scheduled Broadcast, once: only the first caller moves it to sending and queues its job. The Campaign
     * is locked meanwhile, so its offer cannot change under a Broadcast that starts (D7), and staff cannot pause or end
     * it half way (K1): a paused or ended Campaign's Broadcast does not start. A repeating Campaign's next send is
     * scheduled as this one starts.
     */
    public static function start(Broadcast $broadcast): bool
    {
        $started = DB::transaction(function () use ($broadcast): int {
            $campaign = Campaign::query()->withoutGlobalScope('tenant')->whereKey($broadcast->campaign_id)->lockForUpdate()->first();

            // Paused or ended (K1): it waits, or was cancelled by End.
            if (! CampaignLifecycle::sends($campaign)) {
                return 0;
            }

            $started = Broadcast::query()->withoutGlobalScope('tenant')->whereKey($broadcast->id)
                ->where('status', BroadcastStatus::Scheduled)
                ->update(['status' => BroadcastStatus::Sending, 'started_at' => now(), 'updated_at' => now()]);

            if ($started === 1) {
                /** @var Campaign $campaign */
                CampaignLifecycle::repeat($campaign, Broadcast::query()->withoutGlobalScope('tenant')->findOrFail($broadcast->id));
                CampaignLifecycle::settle($campaign->id);
            }

            return $started;
        });

        if ($started === 1) {
            self::dispatch($broadcast->tenant_id, $broadcast->id);
        }

        return $started === 1;
    }

    public function uniqueId(): string
    {
        return (string) $this->broadcastId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(SegmentFacts $facts, Outreach $outreach, Messaged $messaged, SendCost $cost, PaymentCheck $payment, BroadcastMessages $messages): void
    {
        CurrentTenant::run($this->tenantId, function () use ($facts, $outreach, $messaged, $cost, $payment, $messages): void {
            $broadcast = Broadcast::query()->with(['campaign', 'segment', 'segmentVersion'])->find($this->broadcastId);

            if ($broadcast?->status !== BroadcastStatus::Sending || $broadcast->campaign === null) {
                return;
            }

            $campaign = $broadcast->campaign;

            try {
                // Before anything is given or sent: text written before slice 9d may leave no room for the link (D10).
                Outreach::checkFits($broadcast);

                if ($broadcast->recipients === null && ! $this->snapshot($broadcast, $facts, $outreach, $messaged, $cost, $payment)) {
                    return;
                }

                $memberIds = $this->audience($broadcast);

                // A Follow Up gives no second Voucher (K2d).
                if (($offer = $campaign->toOffer()) !== null && $broadcast->offer_issue_id === null && $broadcast->follow_up === null) {
                    $broadcast->offer_issue_id = $outreach->giveOffer($offer, $this->newToCampaign($broadcast), IssueSource::broadcast(
                        $broadcast->id, $campaign->name, (int) $broadcast->segment_id, (int) $broadcast->segment_version_id,
                        $broadcast->segment->displayName(), $broadcast->facts_as_of, (int) $broadcast->scheduled_by,
                    ));
                    $broadcast->save();
                }

                $outreach->deliver($broadcast, $memberIds, $campaign->toOffer());
                $this->holdIfStopped($broadcast, $messages);

                $broadcast->forceFill(['status' => BroadcastStatus::Sent, 'sent_at' => now(), 'finished_at' => now()])->save();
            } catch (CannotSendBroadcast $exception) {
                $this->fail($broadcast, $exception->getMessage());
            }
        });
    }

    /**
     * Staff paused or ended the Campaign while this send was being queued (K2e): what the pause or end could not see
     * yet is held or cancelled now. The Campaign's lock orders the two, so one of them always does it.
     */
    private function holdIfStopped(Broadcast $broadcast, BroadcastMessages $messages): void
    {
        DB::transaction(function () use ($broadcast, $messages): void {
            $campaign = Campaign::query()->whereKey($broadcast->campaign_id)->lockForUpdate()->first(['id', 'status']);

            match ($campaign?->status) {
                CampaignStatus::Paused => $messages->pause([$broadcast->id]),
                CampaignStatus::Ended => $messages->cancel([$broadcast->id]),
                default => null,
            };
        });
    }

    public function failed(?Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, function (): void {
            $broadcast = Broadcast::query()->find($this->broadcastId);

            if ($broadcast?->status === BroadcastStatus::Sending) {
                $this->fail($broadcast, __('Something went wrong while sending it. What was sent is shown below.'));
            }
        });
    }

    /**
     * Checks everything that would refuse the Broadcast, then freezes its Members as of the last Closed Day, less those
     * a Campaign with the same goal messaged in the last 14 days when it leaves them out (K2d); a Follow Up's are the
     * Campaign's own. False when the marts were rebuilt under it, and it will try again. Its text was checked at the
     * review and is frozen.
     *
     * @throws CannotSendBroadcast
     */
    private function snapshot(Broadcast $broadcast, SegmentFacts $facts, Outreach $outreach, Messaged $messaged, SendCost $cost, PaymentCheck $payment): bool
    {
        // The push is staff's, the brand filled in now: a renamed Tenant may no longer fit (slice 9c).
        if ($broadcast->sendsPush()) {
            Outreach::composePush((string) $broadcast->push_title, (string) $broadcast->push_body);
        }

        $asOf = null;
        $leftOut = null;

        if ($broadcast->follow_up !== null) {
            $memberIds = $broadcast->campaign === null ? [] : (new FollowUpAudience($messaged))->members($broadcast->campaign, $broadcast->follow_up);

            if ($memberIds === []) {
                throw new CannotSendBroadcast(__('Nobody is left to follow up.'));
            }
        } else {
            if ($broadcast->segment === null || $broadcast->segmentVersion === null) {
                throw new CannotSendBroadcast(__('Choose a Segment.'));
            }

            if ($broadcast->segment->isArchived()) {
                throw new CannotSendBroadcast(__('That Segment has been archived.'));
            }

            if (($offer = $broadcast->campaign?->toOffer()) !== null) {
                $outreach->checkOffer($offer);
            }

            $asOf = FactsAsOf::latest() ?? throw new CannotSendBroadcast(__('The Member facts have not been built yet, so the Segment has no Members to send to.'));
            $rules = $broadcast->segmentVersion->rules();
            $memberIds = $facts->memberIds($broadcast->campaign?->audience($rules) ?? $rules, $asOf->date);

            // dbt rebuilds the marts in place: Members read across a rebuild would mix two days.
            if (FactsAsOf::latest()?->date->equalTo($asOf->date) !== true) {
                $this->release(60);

                return false;
            }

            if ($memberIds === []) {
                throw new CannotSendBroadcast(__('The Segment has no Members.'));
            }

            if ($broadcast->leave_out_recent) {
                $recent = $this->recentlyMessaged($broadcast, $memberIds, $messaged);
                $memberIds = array_values(array_diff($memberIds, $recent));
                $leftOut = count($recent);

                if ($memberIds === []) {
                    throw new CannotSendBroadcast(__('A Campaign or Automation with the same goal messaged every Member of the Segment in the last 14 days.'));
                }
            }
        }

        // Once, with the Members known: a refusal fails the send with nothing given or sent (K2e).
        if (! $payment->allows($this->tenantId, $cost->atMost($broadcast, count($memberIds)))) {
            throw new CannotSendBroadcast(__('The send could not be paid for.'));
        }

        DB::transaction(function () use ($broadcast, $asOf, $memberIds, $leftOut): void {
            foreach (array_chunk($memberIds, 1000) as $chunk) {
                DB::table('broadcast_audiences')->insert(array_map(
                    fn (string $memberId): array => ['broadcast_id' => $broadcast->id, 'member_id' => $memberId],
                    $chunk,
                ));
            }

            $broadcast->forceFill(['facts_as_of' => $asOf?->date, 'recipients' => count($memberIds), 'left_out_recent' => $leftOut])->save();
        });

        return true;
    }

    /**
     * Of these Members, those another Campaign with the same goal, or the Automation serving it, messaged in the last 14
     * days (K2d, K8b).
     *
     * @param  list<string>  $memberIds
     * @return list<string>
     */
    private function recentlyMessaged(Broadcast $broadcast, array $memberIds, Messaged $messaged): array
    {
        $campaign = $broadcast->campaign;

        return $campaign === null ? [] : (new RecentOverlap($messaged))->members($campaign->goal, $campaign->id, $memberIds);
    }

    /**
     * @return list<string>
     */
    private function audience(Broadcast $broadcast): array
    {
        return DB::table('broadcast_audiences')->where('broadcast_id', $broadcast->id)->orderBy('member_id')->pluck('member_id')->all();
    }

    /**
     * The Snapshot's Members whom no earlier Broadcast of the Campaign gave its offer (D5; slice 13g, D17): a reminder
     * to the same Segment gives nothing new. A Broadcast "gave" it to everyone in its Snapshot, those it left out too.
     *
     * @return list<string>
     */
    private function newToCampaign(Broadcast $broadcast): array
    {
        return DB::table('broadcast_audiences as audience')
            ->where('audience.broadcast_id', $broadcast->id)
            ->whereNotExists(fn ($query) => $query->from('broadcast_audiences as given')
                ->join('broadcasts', 'broadcasts.id', '=', 'given.broadcast_id')
                ->where('broadcasts.campaign_id', $broadcast->campaign_id)
                ->where('broadcasts.id', '<>', $broadcast->id)
                ->whereNotNull('broadcasts.offer_issue_id')
                ->whereColumn('given.member_id', 'audience.member_id'))
            ->orderBy('audience.member_id')
            ->pluck('audience.member_id')
            ->all();
    }

    private function fail(Broadcast $broadcast, string $reason): void
    {
        $broadcast->forceFill(['status' => BroadcastStatus::Failed, 'failure' => $reason, 'finished_at' => now()])->save();

        if ($broadcast->campaign_id !== null) {
            CampaignLifecycle::settle($broadcast->campaign_id);
        }
    }
}
