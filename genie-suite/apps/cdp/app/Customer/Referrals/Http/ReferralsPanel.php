<?php

namespace App\Customer\Referrals\Http;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralCode;
use App\Customer\Referrals\ReferralInvite;
use App\Customer\Referrals\ReferralStatus;
use App\Customer\Vouchers\Voucher;

/**
 * A Member's referrals on their profile (CDP hi-fi v1.0 `member.html`, Referrals; D5), a Mobile App part: who referred
 * them, under Sign-up's Referred By, and the friends they referred, all time, on the Referrals tab, with the invites
 * they sent and their code.
 */
final class ReferralsPanel
{
    /** The friends listed; a Member with more is read on All Referrals. */
    public const int MAX_FRIENDS = 200;

    /**
     * @return array<string, mixed>
     */
    public static function for(Member $member): array
    {
        $today = BusinessDay::today();
        $programme = ProgrammeVersion::current();
        $referredBy = Referral::query()->with('referrer')->where('member_id', $member->id)->first();
        $friends = Referral::query()->with('member')->where('referrer_id', $member->id)
            ->orderByDesc('joined_on')->orderByDesc('id')->limit(self::MAX_FRIENDS)->get();
        $rows = $friends->map(fn (Referral $referral): array => ReferralRow::of($referral, $today));
        $voucherIds = $rows->flatMap(fn (array $row): array => [$row['referrerReward']['voucherId'], $row['memberReward']['voucherId']])
            ->merge($referredBy === null ? [] : [$referredBy->rules['member_reward']['voucher_id'] ?? null])
            ->filter()->unique()->values()->all();

        return [
            'code' => ReferralCode::query()->where('member_id', $member->id)->value('code'),
            'invites' => ReferralInvite::query()->where('member_id', $member->id)->count(),
            'referredBy' => $referredBy === null ? null : ReferralRow::of($referredBy, $today),
            'friends' => $rows->all(),
            'total' => Referral::query()->where('referrer_id', $member->id)->count(),
            // Successful referrals, as Referral Performance counts them: rewarded, and not taken back since.
            'successful' => Referral::query()->where('referrer_id', $member->id)->where('status', ReferralStatus::Rewarded)->count(),
            'voucherNames' => $voucherIds === [] ? (object) [] : Voucher::query()->whereKey($voucherIds)->pluck('name', 'id')
                ->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all(),
            'pointsName' => ['one' => $programme->points_name_one, 'many' => $programme->points_name_many],
        ];
    }
}
