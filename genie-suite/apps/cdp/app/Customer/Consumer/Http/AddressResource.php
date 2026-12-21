<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Members\MemberAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of a Member's delivery addresses (HITL 11), in Malaysia.
 *
 * @mixin MemberAddress
 */
final class AddressResource extends JsonResource
{
    /** One address is the body itself, as the API's other records are; a list is in `data`. */
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @format uuid */
            'id' => $this->id,
            'label' => $this->label,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'state' => $this->state,
            /** Their primary address: the one their City and State come from. Exactly one of theirs is. */
            'primary' => $this->is_primary,
        ];
    }
}
