<?php

namespace App\Customer\Referrals\Http;

use App\Customer\Members\Member;
use App\Customer\Referrals\Referral;
use Carbon\CarbonImmutable;

/**
 * One referral as All Referrals and a Member's Referrals tab show it: both Members, the day the friend joined, their
 * first order that qualified, how far it got, and what each side was given.
 */
final class ReferralRow
{
    /**
     * @return array<string, mixed>
     */
    public static function of(Referral $referral, CarbonImmutable $today): array
    {
        return [
            'id' => $referral->id,
            'referrer' => self::member($referral->referrer),
            'member' => self::member($referral->member),
            'joinedOn' => $referral->joined_on->toDateString(),
            'expiresOn' => $referral->expires_on?->toDateString(),
            'state' => $referral->state($today),
            'blockedReason' => $referral->blocked_reason,
            'firstOrderOn' => $referral->qualified_on?->toDateString(),
            'firstOrderAmount' => $referral->first_order_amount,
            'minOrder' => $referral->rules['min_order'],
            'referrerReward' => self::side($referral, 'referrer'),
            'memberReward' => self::side($referral, 'member'),
            'takenBackAt' => $referral->taken_back_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: string, code: string, name: string|null, anonymised: bool}
     */
    private static function member(Member $member): array
    {
        return ['id' => $member->id, 'code' => $member->code, 'name' => $member->trashed() ? null : $member->name, 'anonymised' => $member->trashed()];
    }

    /**
     * What one side was promised under its rules, and what it was given: `given`, `capped` (the referrer's yearly cap),
     * `not_given` (with why), `none` (no reward), or null while it waits.
     *
     * @param  'referrer'|'member'  $side
     * @return array{kind: string|null, voucherId: int|null, points: int|null, outcome: string|null, note: string|null}
     */
    private static function side(Referral $referral, string $side): array
    {
        $promised = $referral->rules["{$side}_reward"];

        return [
            'kind' => $promised['kind'] ?? null,
            'voucherId' => $promised['voucher_id'] ?? null,
            'points' => $referral->{"{$side}_points"} ?? ($promised['points'] ?? null),
            'outcome' => $referral->{"{$side}_outcome"}?->value,
            'note' => $referral->{"{$side}_note"},
        ];
    }
}
