<?php

namespace App\Campaigns\Http;

use App\Campaigns\Campaign;
use App\Campaigns\CampaignLifecycle;
use App\Campaigns\CampaignLog;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\CannotSendBroadcast;
use App\Campaigns\FollowUp;
use App\Campaigns\FollowUpAudience;
use App\Customer\Messaging\BroadcastMessages;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff's moves on a Campaign (prototype v1.1, K1): Pause, Resume, End, and Cancel, which takes a Campaign that has
 * sent nothing back to a draft. Each is refused, with nothing changed, when the Campaign is no longer in a state it
 * applies to, as when two people act on it at once. From its page (K6c): Follow Up, and a self-promote Campaign's
 * Promotion Spend.
 */
final class CampaignStateController
{
    /**
     * Pause holds what is still queued; its toast names the Campaign and how many messages wait, with Undo (v1.1
     * `pauseC`). Undoing Resume pauses it with no toast of its own.
     */
    public function pause(Request $request, Campaign $campaign, CampaignLifecycle $lifecycle, BroadcastMessages $messages): RedirectResponse
    {
        if (! $lifecycle->pause($this->user($request)->id, $campaign)) {
            return $this->refused($campaign, __('Only a running Campaign can be paused.'));
        }

        $held = $this->waiting($campaign, $messages);

        return $this->toast($request, $campaign, $held
            ? trans_choice('{1} :name paused. 1 queued message is held until you resume.|[2,*] :name paused. :count queued messages are held until you resume.', $held, ['name' => $campaign->name, 'count' => number_format($held)])
            : __(':name paused. No new sends until you resume.', ['name' => $campaign->name]),
            route('campaigns.resume', [$campaign, 'undo' => 1], false));
    }

    /**
     * Resume sends what was held; its toast says how many go out, with Undo (v1.1 `pauseC`). Undoing Pause resumes it
     * with no toast of its own.
     */
    public function resume(Request $request, Campaign $campaign, CampaignLifecycle $lifecycle, BroadcastMessages $messages): RedirectResponse
    {
        // Counted before the move: once resumed, the held messages start to go.
        $held = $this->waiting($campaign, $messages);

        if (! $lifecycle->resume($this->user($request)->id, $campaign)) {
            return $this->refused($campaign, __('Only a paused Campaign can be resumed.'));
        }

        return $this->toast($request, $campaign, $held
            ? trans_choice('{1} :name resumed. The 1 held message is going out.|[2,*] :name resumed. The :count held messages are going out.', $held, ['name' => $campaign->name, 'count' => number_format($held)])
            : __(':name resumed', ['name' => $campaign->name]),
            route('campaigns.pause', [$campaign, 'undo' => 1], false));
    }

    public function end(Request $request, Campaign $campaign, CampaignLifecycle $lifecycle): RedirectResponse
    {
        return $this->done($campaign, $lifecycle->end($this->user($request)->id, $campaign),
            __('Campaign ended. Nothing more is sent; its results go on counting the orders that follow its messages.'),
            __('This Campaign cannot be ended.'));
    }

    /**
     * Cancel Send: back to the drafts, the toast linking to All Campaigns (v1.1 `doCancel`).
     */
    public function cancel(Request $request, Campaign $campaign, CampaignLifecycle $lifecycle): RedirectResponse
    {
        if (! $lifecycle->cancel($this->user($request)->id, $campaign)) {
            return $this->refused($campaign, __('Only a scheduled Campaign that has sent nothing can be cancelled.'));
        }

        return to_route('campaigns.show', $campaign)->with('toast', CampaignsController::toast(
            __('Send cancelled. The campaign is under Drafts.'),
            view: ['href' => route('campaigns.index', [], false), 'label' => __('All Campaigns')],
        ));
    }

    /**
     * Follow Up (`followUp`): now, with the message the Campaign's latest send went out with, to whom staff chose.
     */
    public function followUp(Request $request, Campaign $campaign, CampaignLifecycle $lifecycle, FollowUpAudience $audience): RedirectResponse
    {
        $who = FollowUp::from($request->validate(['who' => ['required', Rule::enum(FollowUp::class)]])['who']);
        $count = count($audience->members($campaign, $who));

        if ($count === 0) {
            return back()->with('error', __('Nobody is left to follow up.'));
        }

        try {
            $lifecycle->followUp($this->user($request)->id, $campaign, $who);
        } catch (CannotSendBroadcast $refused) {
            return back()->with('error', $refused->getMessage());
        }

        return to_route('campaigns.show', $campaign)->with('status', trans_choice('{1} Follow-up sending to 1 member.|[2,*] Follow-up sending to :count members.', $count, ['count' => number_format($count)]));
    }

    /**
     * A self-promote Campaign's Promotion Spend (`editSpend`): what was paid to promote it, in ringgit, counted in its
     * cost and ROI.
     */
    public function promotionSpend(Request $request, Campaign $campaign, CampaignLog $log): RedirectResponse
    {
        $spend = $request->validate(['promotion_spend' => ['nullable', 'numeric', 'min:0', 'max:9999999999']])['promotion_spend'];

        if ($campaign->timing !== CampaignTiming::SelfPromote || $campaign->status === CampaignStatus::Draft) {
            return back()->with('error', __('Only a self-promote Campaign has a Promotion Spend.'));
        }

        $campaign->promotion_spend = $spend === null || (float) $spend === 0.0 ? null : number_format((float) $spend, 2, '.', '');
        $log->together(fn (): bool => $campaign->save() && $log->campaign($this->user($request)->id, 'campaign.update', $campaign));

        return back()->with('status', __('Promotion spend saved.'));
    }

    private function done(Campaign $campaign, bool $moved, string $status, string $error): RedirectResponse
    {
        return to_route('campaigns.show', $campaign)->with(...$moved ? ['status', $status] : ['error', $error]);
    }

    private function refused(Campaign $campaign, string $error): RedirectResponse
    {
        return to_route('campaigns.show', $campaign)->with('error', $error);
    }

    /**
     * The move's toast, with an Undo that makes the opposite move silently (`?undo=1`), as v1.1's Undo does.
     */
    private function toast(Request $request, Campaign $campaign, string $message, string $undo): RedirectResponse
    {
        $page = to_route('campaigns.show', $campaign);

        return $request->boolean('undo') ? $page : $page->with('toast', CampaignsController::toast($message, undo: $undo));
    }

    /**
     * The messages its sends have still to hand over: queued, or held while it is paused.
     */
    private function waiting(Campaign $campaign, BroadcastMessages $messages): int
    {
        $progress = $messages->progress($campaign->broadcasts()->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all());

        return array_sum(array_map(fn (?array $counts): int => $counts === null ? 0 : $counts['queued'] + $counts['held'], $progress));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
