<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Changes\CdpChangeLog;
use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Messaging\BroadcastMessages;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A Campaign's state (prototype v1.1, K1), kept on the record so lists can filter by it. Draft, Scheduled and Running
 * follow the Campaign's sends: a send that went out makes it Running, one waiting makes it Scheduled, none a Draft.
 * Paused and Ended are staff's or the clock's, and no send moves a Campaign out of them. A Campaign with nothing left to
 * send ends RUNS_ON_DAYS after its last send, when the orders it can be credited with are in (ADR-045), an announcement
 * as its last send is out, since it is judged on delivery alone (`campaign.html`, CMP-025); a self-promote Campaign runs
 * from its first day to its last.
 *
 * Every move locks the Campaign, so a send starting and staff pausing never cross.
 */
final readonly class CampaignLifecycle
{
    /** How long a Campaign runs on after its last send: ADR-045's window. */
    public const int RUNS_ON_DAYS = 14;

    /** A send's message: what a repeat copies from the send before it, and a Follow Up from the Campaign's latest. */
    public const array MESSAGE = [
        'body', 'text', 'encoding', 'channels', 'push_title', 'push_body', 'whatsapp_template_id',
        'whatsapp_template_version_id', 'fills', 'no_app_body', 'no_app_text',
    ];

    public function __construct(private CdpChangeLog $log, private BroadcastMessages $messages) {}

    /**
     * Brings the Campaign's state in line with its sends, unless staff or the clock settled it.
     */
    public static function settle(int $campaignId): void
    {
        DB::transaction(function () use ($campaignId): void {
            $campaign = self::lock($campaignId);

            if ($campaign === null || $campaign->status->isSettledByStaff()) {
                return;
            }

            $status = self::followed($campaign);

            if ($status !== $campaign->status) {
                $campaign->forceFill(['status' => $status])->save();
            }
        });
    }

    /**
     * Whether the Campaign lets a send start: not while staff have paused or ended it.
     */
    public static function sends(?Campaign $campaign): bool
    {
        return $campaign !== null && ! $campaign->status->isSettledByStaff();
    }

    /**
     * Once a repeating Campaign's send starts, its next one is scheduled, a week or a month on, while that falls on
     * or before the Campaign's last day. Called with the Campaign locked, as the send starts.
     */
    public static function repeat(Campaign $campaign, Broadcast $started): ?Broadcast
    {
        if ($started->follow_up !== null || $campaign->timing !== CampaignTiming::Repeating || $campaign->repeat === null || $campaign->ends_on === null) {
            return null;
        }

        // From when it was due, so the sends keep their day and time; one that starts late (resumed after a pause)
        // skips the sends it missed rather than sending them all at once.
        $next = $campaign->repeat->after(CarbonImmutable::instance($started->send_at));

        while (! $next->isFuture()) {
            $next = $campaign->repeat->after($next);
        }

        if ($next->setTimezone(BusinessDay::TIMEZONE)->toDateString() > $campaign->ends_on->toDateString()) {
            return null;
        }

        return Broadcast::query()->withoutGlobalScope('tenant')->create([
            ...$started->only(['tenant_id', 'campaign_id', 'segment_id', 'segment_version_id', ...self::MESSAGE, 'leave_out_recent', 'scheduled_by']),
            'status' => BroadcastStatus::Scheduled,
            'send_at' => $next,
        ]);
    }

    /**
     * Follows the Campaign up, once, now (K2d): to the Members its sends messaged who have not ordered since, or not
     * used its Voucher, with no second Voucher. Only while it runs, and once it has messaged someone; the Members are
     * worked out as it sends, as a Snapshot is.
     *
     * @param  array<string, mixed>|null  $message  the reviewed message's columns: channels, text, push, WhatsApp and
     *                                              fills; null for the Campaign page's Follow Up (FollowUpMessage): the
     *                                              Reminder starter, or the latest send's message until it is approved
     *
     * @throws CannotSendBroadcast
     */
    public function followUp(int $userId, Campaign $campaign, FollowUp $who, ?array $message = null): Broadcast
    {
        $broadcast = $this->log->together(function () use ($userId, $campaign, $who, $message): Broadcast {
            $locked = self::lock($campaign->id);

            if ($locked?->status !== CampaignStatus::Running) {
                throw new CannotSendBroadcast(__('Only a running Campaign can be followed up.'));
            }

            $sends = $locked->broadcasts()->withoutGlobalScope('tenant')->whereNull('follow_up');
            $latest = (clone $sends)->whereIn('status', [BroadcastStatus::Sending, BroadcastStatus::Sent])->latest('started_at')->first();

            if ($latest === null) {
                throw new CannotSendBroadcast(__('Send the Campaign before following it up.'));
            }

            if ($who === FollowUp::NotUsed && $locked->toOffer()?->voucherId === null) {
                throw new CannotSendBroadcast(__('The Campaign gives no Voucher to have used.'));
            }

            $followed = $locked->broadcasts()->withoutGlobalScope('tenant')->whereNotNull('follow_up')
                ->whereNotIn('status', [BroadcastStatus::Cancelled, BroadcastStatus::Failed])->exists();

            if ($followed) {
                throw new CannotSendBroadcast(__('A Campaign is followed up once.'));
            }

            $broadcast = Broadcast::query()->create([
                ...$message ?? FollowUpMessage::of($locked, $latest)->columns,
                'campaign_id' => $locked->id,
                'segment_id' => $latest->segment_id,
                'segment_version_id' => $latest->segment_version_id,
                'follow_up' => $who,
                'leave_out_recent' => false,
                'status' => BroadcastStatus::Scheduled,
                'send_at' => now(),
                'scheduled_by' => $userId,
            ]);
            (new CampaignLog($this->log))->broadcast($userId, 'campaign.follow_up', $broadcast, $locked);

            return $broadcast;
        });

        SendBroadcast::start($broadcast);

        return $broadcast->refresh();
    }

    /**
     * Pause: no new send starts until staff resume, and what its sends have still queued waits, on every channel
     * (K2e). A batch already going out finishes.
     */
    public function pause(int $userId, Campaign $campaign): bool
    {
        return $this->move($userId, $campaign, 'campaign.pause', [CampaignStatus::Running], function (Campaign $locked): CampaignStatus {
            $this->messages->pause(self::sendIds($locked));

            return CampaignStatus::Paused;
        });
    }

    /**
     * Resume: back to what its sends make it. A send whose time passed while paused goes out now, and what waited
     * goes on (K2e).
     */
    public function resume(int $userId, Campaign $campaign): bool
    {
        $resumed = $this->move($userId, $campaign, 'campaign.resume', [CampaignStatus::Paused], fn (Campaign $locked): CampaignStatus => self::followed($locked));

        // Once the Campaign is no longer paused, so a job that runs at once is not held again.
        if ($resumed) {
            $this->messages->resume(self::sendIds($campaign));
        }

        return $resumed;
    }

    /**
     * End: what is still scheduled is cancelled, and nothing more is sent: what its sends have still queued is
     * skipped (K2e). Its results go on counting the orders in the window of its last send (ADR-045).
     */
    public function end(int $userId, Campaign $campaign): bool
    {
        return $this->move($userId, $campaign, 'campaign.end', [CampaignStatus::Scheduled, CampaignStatus::Running, CampaignStatus::Paused], function (Campaign $locked) use ($userId): CampaignStatus {
            self::cancelScheduled($locked, $userId);
            $this->messages->cancel(self::sendIds($locked));
            $locked->ended_at = now();

            return CampaignStatus::Ended;
        });
    }

    /**
     * Cancel: a Campaign that has sent nothing yet goes back to a draft, its scheduled sends cancelled.
     */
    public function cancel(int $userId, Campaign $campaign): bool
    {
        return $this->move($userId, $campaign, 'campaign.cancel', [CampaignStatus::Scheduled], function (Campaign $locked) use ($userId): ?CampaignStatus {
            if ($locked->broadcasts()->whereIn('status', [BroadcastStatus::Sending, BroadcastStatus::Sent])->exists()) {
                return null;
            }

            self::cancelScheduled($locked, $userId);

            return CampaignStatus::Draft;
        });
    }

    /**
     * The clock's moves, for `campaigns:advance`: self-promote Campaigns start on their first day and end after their
     * last; others end RUNS_ON_DAYS after their last send once nothing is left to send.
     *
     * @return array{started: int, ended: int}
     */
    public static function advance(): array
    {
        $today = BusinessDay::today()->toDateString();
        $started = 0;
        $ended = 0;

        $starting = Campaign::query()->withoutGlobalScope('tenant')->where('timing', CampaignTiming::SelfPromote)
            ->where('status', CampaignStatus::Scheduled)->where('starts_on', '<=', $today)->pluck('id');

        foreach ($starting as $id) {
            self::settle($id);
            $started++;
        }

        // Each running Campaign, and each paused self-promote one, is checked: endsAt says whether its time is up.
        $closing = Campaign::query()->withoutGlobalScope('tenant')
            ->where(fn ($query) => $query->where('status', CampaignStatus::Running)
                ->orWhere(fn ($paused) => $paused->where('status', CampaignStatus::Paused)->where('timing', CampaignTiming::SelfPromote)))
            ->pluck('id');

        foreach ($closing as $id) {
            $ended += DB::transaction(function () use ($id): int {
                $campaign = self::lock($id);
                $endsAt = $campaign === null ? null : self::endsAt($campaign);

                if ($campaign === null || $endsAt === null || $endsAt->isFuture() || $campaign->status === CampaignStatus::Ended) {
                    return 0;
                }

                $campaign->forceFill(['status' => CampaignStatus::Ended, 'ended_at' => $endsAt])->save();

                return 1;
            });
        }

        return ['started' => $started, 'ended' => $ended];
    }

    /**
     * When the clock ends the Campaign, or null while it has more to send.
     */
    public static function endsAt(Campaign $campaign): ?CarbonImmutable
    {
        if ($campaign->timing === CampaignTiming::SelfPromote) {
            return $campaign->ends_on === null ? null
                : CarbonImmutable::parse($campaign->ends_on->toDateString(), BusinessDay::TIMEZONE)->addDay()->utc();
        }

        $broadcasts = $campaign->broadcasts()->withoutGlobalScope('tenant');

        if ((clone $broadcasts)->whereIn('status', [BroadcastStatus::Scheduled, BroadcastStatus::Sending])->exists()) {
            return null;
        }

        $last = (clone $broadcasts)->where('status', BroadcastStatus::Sent)->max('sent_at');

        return $last === null ? null : CarbonImmutable::parse($last)->addDays(self::runsOnDays($campaign));
    }

    /**
     * How many days the Campaign runs on after its last send: RUNS_ON_DAYS, for its orders to come in; none for an
     * announcement.
     */
    public static function runsOnDays(Campaign $campaign): int
    {
        return $campaign->goal === CampaignGoal::Announcement ? 0 : self::RUNS_ON_DAYS;
    }

    /**
     * What its sends, or a self-promote Campaign's days, make the Campaign.
     */
    private static function followed(Campaign $campaign): CampaignStatus
    {
        if ($campaign->timing === CampaignTiming::SelfPromote) {
            return match (true) {
                $campaign->status === CampaignStatus::Draft => CampaignStatus::Draft,
                $campaign->starts_on !== null && $campaign->starts_on->toDateString() > BusinessDay::today()->toDateString() => CampaignStatus::Scheduled,
                default => CampaignStatus::Running,
            };
        }

        $broadcasts = $campaign->broadcasts()->withoutGlobalScope('tenant');

        return match (true) {
            (clone $broadcasts)->whereIn('status', [BroadcastStatus::Sending, BroadcastStatus::Sent])->exists() => CampaignStatus::Running,
            (clone $broadcasts)->where('status', BroadcastStatus::Scheduled)->exists() => CampaignStatus::Scheduled,
            default => CampaignStatus::Draft,
        };
    }

    /**
     * A staff move: from one of the states allowed, to what `$to` returns (null refuses it), logged.
     *
     * @param  list<CampaignStatus>  $from
     * @param  Closure(Campaign): ?CampaignStatus  $to
     */
    private function move(int $userId, Campaign $campaign, string $action, array $from, Closure $to): bool
    {
        return $this->log->together(function () use ($userId, $campaign, $action, $from, $to): bool {
            $locked = self::lock($campaign->id);

            if ($locked === null || ! in_array($locked->status, $from, true)) {
                return false;
            }

            $was = $locked->status;
            $status = $to($locked);

            if ($status === null) {
                return false;
            }

            $locked->forceFill(['status' => $status])->save();
            $this->log->record($userId, ChangeArea::Campaigns, $action, ['campaign', $locked->id, $locked->name], [
                'status' => [$was->value, $status->value],
            ]);
            $campaign->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    private static function cancelScheduled(Campaign $campaign, int $userId): void
    {
        $campaign->broadcasts()->withoutGlobalScope('tenant')->where('status', BroadcastStatus::Scheduled)->update([
            'status' => BroadcastStatus::Cancelled,
            'cancelled_by' => $userId,
            'finished_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The Campaign's sends that went out, or are going out: those whose messages may still be queued.
     *
     * @return list<int>
     */
    private static function sendIds(Campaign $campaign): array
    {
        return $campaign->broadcasts()->withoutGlobalScope('tenant')
            ->whereIn('status', [BroadcastStatus::Sending, BroadcastStatus::Sent])->pluck('id')->all();
    }

    private static function lock(int $campaignId): ?Campaign
    {
        return Campaign::query()->withoutGlobalScope('tenant')->lockForUpdate()->find($campaignId);
    }
}
