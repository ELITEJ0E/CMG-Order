<?php

namespace App\Campaigns\Builder;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignLifecycle;
use App\Campaigns\CampaignLog;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Customer\Offers\Offer;
use App\Segments\Segment;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Makes a Campaign from the builder's plan (K5): Save as Draft keeps the plan as it is, at the step staff left; a launch,
 * once PlanCheck finds nothing missing, makes the Campaign, with its goal, timing and offer, and its first send, with
 * the Segment's latest version and the WhatsApp template's approved version pinned, then clears the draft. A
 * self-promote Campaign has no send: it starts on its first day. Edit (K6c) saves a launched Campaign's changes onto
 * its next send, which each later repeat copies; a draft can be deleted.
 */
final readonly class CampaignBuilder
{
    public function __construct(private CampaignLog $log) {}

    public function saveDraft(int $userId, CampaignPlan $plan, ?Campaign $draft): Campaign
    {
        return $this->log->together(function () use ($userId, $plan, $draft): Campaign {
            $columns = [
                'name' => $plan->name === '' ? __('Untitled campaign') : $plan->name,
                'goal' => $plan->goal,
                'goal_details' => $plan->goalDetails(),
                'outlets' => $plan->isSelfPromote() ? null : $plan->outlets,
                ...Offer::columns($plan->voucherId === null ? null : Offer::voucher($plan->voucherId)),
                'draft' => $plan->toArray(),
                'draft_step' => $plan->step,
            ];

            if ($draft === null) {
                $campaign = Campaign::query()->create([...$columns, 'created_by' => $userId]);
                $this->log->campaign($userId, 'campaign.create', $campaign);

                return $campaign;
            }

            $locked = Campaign::query()->lockForUpdate()->findOrFail($draft->id);

            if ($locked->status !== CampaignStatus::Draft) {
                throw new LogicException('Only a draft Campaign is saved as a draft.');
            }

            $locked->update($columns);
            $this->log->campaign($userId, 'campaign.update', $locked);

            return $locked;
        });
    }

    /**
     * The Campaign launched: its first send scheduled, or started when it is sent now, by the caller.
     *
     * @return array{0: Campaign, 1: Broadcast|null}
     */
    public function launch(int $userId, CampaignPlan $plan, ?Campaign $draft): array
    {
        [$campaign, $broadcast] = $this->log->together(function () use ($userId, $plan, $draft): array {
            $columns = [
                'name' => $plan->name,
                'goal' => $plan->goal,
                'goal_details' => $plan->goalDetails(),
                'outlets' => $plan->isSelfPromote() ? null : $plan->outlets,
                ...Offer::columns($plan->voucherId === null ? null : Offer::voucher($plan->voucherId)),
                ...$this->timing($plan),
                // Kept: a Campaign whose first send fails is a draft again, which opens as staff launched it.
                'draft' => $plan->toArray(),
                'draft_step' => $plan->step,
            ];

            if ($draft === null) {
                $campaign = Campaign::query()->create([...$columns, 'created_by' => $userId]);
                $this->log->campaign($userId, 'campaign.create', $campaign);
            } else {
                $campaign = Campaign::query()->lockForUpdate()->findOrFail($draft->id);

                if ($campaign->status !== CampaignStatus::Draft) {
                    throw new LogicException('Only a draft Campaign is launched.');
                }

                $campaign->update($columns);
                $this->log->campaign($userId, 'campaign.update', $campaign);
            }

            if ($plan->isSelfPromote()) {
                // No send makes it Scheduled or Running: its days do.
                $campaign->forceFill(['status' => CampaignStatus::Scheduled])->save();
                CampaignLifecycle::settle($campaign->id);

                return [$campaign->refresh(), null];
            }

            $broadcast = $campaign->broadcasts()->create([
                ...self::send($plan),
                'tenant_id' => $campaign->tenant_id,
                'status' => BroadcastStatus::Scheduled,
                'scheduled_by' => $userId,
            ]);
            $this->log->broadcast($userId, $plan->sendAt() === null ? 'broadcast.send' : 'broadcast.schedule', $broadcast, $campaign);
            CampaignLifecycle::settle($campaign->id);

            return [$campaign->refresh(), $broadcast];
        });

        return [$campaign, $broadcast];
    }

    /**
     * Whether Edit can change it (K6c): a Campaign not yet ended with a send still to go, whose changes apply from that
     * send; or a self-promote Campaign not yet ended, whose name, places, end and Promotion Spend apply at once.
     */
    public static function editable(Campaign $campaign): bool
    {
        if (! in_array($campaign->status, [CampaignStatus::Scheduled, CampaignStatus::Running, CampaignStatus::Paused], true)) {
            return false;
        }

        return $campaign->timing === CampaignTiming::SelfPromote || self::nextSend($campaign) !== null;
    }

    /**
     * The send Edit changes: the next one still scheduled, a Follow Up aside.
     */
    public static function nextSend(Campaign $campaign): ?Broadcast
    {
        return $campaign->broadcasts()->whereNull('follow_up')->where('status', BroadcastStatus::Scheduled)->orderBy('send_at')->first();
    }

    /**
     * Save Changes (K6c): the plan, checked whole, onto the Campaign and its next send. Its goal never changes, nor its
     * offer once a send has given it (D7); a self-promote Campaign keeps its first day once it has started. Sends already
     * made stay as they were.
     *
     * @throws CannotEditCampaign
     */
    public function saveChanges(int $userId, CampaignPlan $plan, Campaign $campaign): Campaign
    {
        return $this->log->together(function () use ($userId, $plan, $campaign): Campaign {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if (! self::editable($locked)) {
                throw new CannotEditCampaign(__('This Campaign has nothing left to change. Its sends have gone out, or it has ended.'));
            }

            if ($plan->goal !== $locked->goal) {
                throw new CannotEditCampaign(__('A Campaign keeps its goal. To change it, duplicate the Campaign.'));
            }

            if ($plan->voucherId !== $locked->voucher_id && $locked->isOfferFixed()) {
                throw new CannotEditCampaign(__('The voucher stays as it is once a message has given it.'), 'voucher_id');
            }

            $timing = $this->timing($plan);

            if ($plan->isSelfPromote() && $locked->status !== CampaignStatus::Scheduled) {
                // Started: its first day has passed.
                $timing['starts_on'] = $locked->starts_on;
            }

            $locked->update([
                'name' => $plan->name,
                'goal_details' => $plan->goalDetails(),
                'outlets' => $plan->isSelfPromote() ? null : $plan->outlets,
                ...Offer::columns($plan->voucherId === null ? null : Offer::voucher($plan->voucherId)),
                ...$timing,
                'draft' => $plan->toArray(),
            ]);
            $this->log->campaign($userId, 'campaign.update', $locked);

            if ($plan->isSelfPromote()) {
                CampaignLifecycle::settle($locked->id);

                return $locked->refresh();
            }

            $next = self::nextSend($locked) ?? throw new CannotEditCampaign(__('Its next send has started going out. Edit the one after it.'));

            if ($plan->when === 'now') {
                throw new CannotEditCampaign(__('Choose when the next send goes out.'), 'when');
            }

            $next->update(self::send($plan));
            $this->log->broadcast($userId, 'broadcast.update', $next, $locked);
            CampaignLifecycle::settle($locked->id);

            return $locked->refresh();
        });
    }

    /**
     * Delete Draft (K6c): a draft only, marked deleted, as it may hold sends it cancelled, which are kept.
     *
     * @throws CannotEditCampaign
     */
    public function deleteDraft(int $userId, Campaign $campaign): void
    {
        $this->log->together(function () use ($userId, $campaign): void {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if ($locked->status !== CampaignStatus::Draft) {
                throw new CannotEditCampaign(__('Only a draft can be deleted. End the Campaign instead.'));
            }

            $locked->delete();
            $this->log->deleted($userId, $locked);
        });
    }

    /**
     * The send's columns from a plan PlanCheck passed: its Segment's latest version, and its message as PlanMessage
     * keeps it.
     *
     * @return array<string, mixed>
     */
    public static function send(CampaignPlan $plan): array
    {
        $segment = Segment::query()->active()->with('latestVersion')->findOrFail($plan->segmentId);

        return [
            'segment_id' => $segment->id,
            'segment_version_id' => $segment->latestVersion->id,
            ...$plan->message()->columns(),
            'leave_out_recent' => $plan->goal !== CampaignGoal::Scratch && $plan->leaveOutRecent,
            'send_at' => $plan->sendAt() ?? CarbonImmutable::now(),
        ];
    }

    /**
     * The Campaign's timing columns: once, repeating to its last day, or a self-promote Campaign's dates.
     *
     * @return array<string, mixed>
     */
    private function timing(CampaignPlan $plan): array
    {
        if ($plan->isSelfPromote()) {
            return [
                'timing' => CampaignTiming::SelfPromote, 'repeat' => null, 'starts_on' => $plan->startsOn, 'ends_on' => $plan->endsOn,
                'places' => $plan->places, 'promotion_spend' => $plan->promotionSpend,
            ];
        }

        $repeating = $plan->when === 'repeat';

        return [
            'timing' => $repeating ? CampaignTiming::Repeating : CampaignTiming::Once,
            'repeat' => $repeating ? $plan->repeat : null,
            'starts_on' => null,
            'ends_on' => $repeating ? $plan->endsOn : null,
            'places' => null,
            'promotion_spend' => null,
        ];
    }
}
