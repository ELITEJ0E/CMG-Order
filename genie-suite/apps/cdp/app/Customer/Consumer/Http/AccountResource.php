<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\MemberResource;
use App\Customer\Members\Channel;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A signed-in Member's own account (K2, K3, slice 13c, D2): their profile, their consent per channel, and their
 * loyalty standing, the same as Sign-in answers.
 *
 * @mixin Member
 */
final class AccountResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $granted = Member::grantedChannels([$this->id])->get($this->id, []);

        return [
            'member_id' => $this->id,
            /**
             * The Member's own phone, proven at Sign-in, in E.164. Only staff change it.
             *
             * @example +60123456789
             */
            'phone' => MalaysianPhone::e164($this->phone),
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            /** @format date */
            'birthday' => $this->birthday?->toDateString(),
            'gender' => $this->gender,
            /** When they became a Member. */
            'joined_at' => $this->created_at->toIso8601String(),
            /**
             * Whether they consent to marketing on each channel now.
             *
             * @var array{sms: bool, email: bool, whatsapp: bool}
             */
            'consent' => collect(Channel::cases())->mapWithKeys(fn (Channel $channel): array => [$channel->value => in_array($channel, $granted, true)])->all(),
            /** Their loyalty standing, as Sign-in gives it. */
            'standing' => new MemberResource($this->resource),
        ];
    }
}
