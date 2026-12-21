<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Loyalty\PointEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of a Member's Points Ledger, as the Member sees it (slice 13c, R6): not staff's note on an adjustment.
 *
 * @mixin PointEntry
 */
final class PointsHistoryEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'entry_id' => $this->id,
            /**
             * Why the points changed: `earn` on an order, `redeem` spent (points-to-cash, or a Reward), `order_change`
             * when an order's void, refund or new version changed what it earned, `given_back` when an order's void or
             * refund gave back points spent on it (negative when a newer version takes them again), `expire`, `adjust`
             * by the Tenant's staff, `profile` for completing the profile, `opening`, the balance imported from the system
             * the Tenant used before (HITL 60), or `referral` for a friend's referral (negative when a void or refund
             * takes it back).
             */
            'kind' => $this->kind,
            /** Signed: negative when points left the balance. */
            'points' => $this->points,
            'balance_after' => $this->balance_after,
            /** The order the points came from or were spent on, if any. */
            'order_id' => $this->pos_order_id,
            /** On a Reward's exchange: the copy of the Voucher it put in the Wallet. */
            'member_voucher_id' => $this->member_voucher_id,
            /** On `profile`: the Campaign or Automation whose offer gave them. */
            'offer_name' => $this->offerIssue?->source_name,
            'recorded_at' => $this->recorded_at->toIso8601String(),
        ];
    }
}
