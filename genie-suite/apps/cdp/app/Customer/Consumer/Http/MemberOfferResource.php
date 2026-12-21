<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Offers\MemberOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of a Member's open points offers (slice 13g, D22).
 *
 * @mixin MemberOffer
 */
final class MemberOfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'offer_id' => $this->issue->id,
            /** `profile`: points for completing the profile in the app, the only kind for now. */
            'kind' => $this->issue->offer->value,
            /** The Campaign's or Automation's name. */
            'name' => $this->issue->source_name,
            /** The points it gives. */
            'points' => (int) $this->issue->points,
            /** Its first and last days, in Malaysian time. */
            'starts_on' => $this->issue->starts_on?->toDateString(),
            'ends_on' => $this->issue->ends_on?->toDateString(),
            /** The profile points were earned: nothing more to earn from it. */
            'used' => $this->used,
        ];
    }
}
