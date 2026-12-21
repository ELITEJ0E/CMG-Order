<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\Messaging\Messaged;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whom a Campaign's Follow Up goes to (K2d, K6c): the Members its own sends messaged, less those who have ordered
 * since its first send, or used a copy of its Voucher. One rule for the Follow Up dialog's counts and for the send,
 * which reads it again as it goes out.
 */
final readonly class FollowUpAudience
{
    public function __construct(private Messaged $messaged) {}

    /**
     * @return list<string>
     */
    public function members(Campaign $campaign, FollowUp $who): array
    {
        $sends = $this->sends($campaign);

        return $this->left($sends, $this->messaged->members($sends->modelKeys()), $who);
    }

    /**
     * How many each choice would reach, for the dialog: null for *have not used the Voucher* when the Campaign gives
     * none, and the day of its first send, which *have not ordered since* counts from.
     *
     * @return array{since: CarbonInterface|null, notOrdered: int, notUsed: int|null}
     */
    public function counts(Campaign $campaign): array
    {
        $sends = $this->sends($campaign);
        $reached = $this->messaged->members($sends->modelKeys());

        return [
            'since' => $sends->first()?->started_at,
            'notOrdered' => count($this->left($sends, $reached, FollowUp::NotOrdered)),
            'notUsed' => $campaign->voucher_id === null ? null : count($this->left($sends, $reached, FollowUp::NotUsed)),
        ];
    }

    /**
     * The Campaign's own sends that have gone out, first first; a Follow Up is not one.
     *
     * @return Collection<int, Broadcast>
     */
    private function sends(Campaign $campaign): Collection
    {
        return Broadcast::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $campaign->tenant_id)
            ->where('campaign_id', $campaign->id)
            ->whereNull('follow_up')
            ->whereIn('status', [BroadcastStatus::Sending->value, BroadcastStatus::Sent->value])
            ->orderBy('started_at')
            ->get(['id', 'started_at', 'offer_issue_id']);
    }

    /**
     * @param  Collection<int, Broadcast>  $sends
     * @param  list<string>  $reached
     * @return list<string>
     */
    private function left(Collection $sends, array $reached, FollowUp $who): array
    {
        return match ($who) {
            FollowUp::NotOrdered => $this->messaged->notOrderedSince($reached, $sends->first()?->started_at ?? now()),
            FollowUp::NotUsed => $this->messaged->notUsed($reached, $sends->pluck('offer_issue_id')->filter()->values()->all()),
        };
    }
}
