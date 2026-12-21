<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\MemberResource;
use App\Customer\Rewards\RewardExchange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An exchange of points for a Reward: what was spent, the copy of the Voucher now in the Wallet, and the Member's
 * standing after it.
 *
 * @mixin RewardExchange
 */
final class RewardExchangeResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The Points Ledger entry that spent the points, as the points history lists it. */
            'exchange_id' => $this->entry->id,
            'reward_id' => $this->reward->id,
            /** The points spent. */
            'points' => -$this->entry->points,
            /** The copy now in the Member's Wallet: hold it on an order like any other. */
            'member_voucher_id' => $this->copy->id,
            'exchanged_at' => $this->entry->recorded_at->toIso8601ZuluString(),
            /** The Member's standing after the exchange, as Sign-in answers it. */
            'member' => new MemberResource($this->copy->member),
        ];
    }
}
