<?php

namespace App\Customer\Members;

use App\Customer\CustomerDatabase;
use App\Models\User;

/**
 * Do Not Direct Market (HITL 10a): at the Member's request, staff withdraw their consent on every channel, so no
 * Campaign or Automation reaches them. The Member can opt in again themselves, in the mini program or the app, or ask
 * staff to Allow Marketing Again (prototype v1.1 `member.html`), which gives back the channels it withdrew. Their
 * account, points and sign-in codes are not affected.
 */
final class DoNotDirectMarket
{
    /**
     * @return bool whether any channel was withdrawn: none when the Member had no consent to withdraw
     */
    public function handle(Member $member, ConsentRequestVia $via, User $by): bool
    {
        return CustomerDatabase::transaction(function () use ($member, $via, $by): bool {
            // Locked as the Member's own changes are, so a grant cannot slip in between the read and the withdrawal.
            Member::query()->whereKey($member->id)->lockForUpdate()->sole();
            $channels = Member::grantedChannels([$member->id])->get($member->id, []);
            $now = now();

            foreach ($channels as $channel) {
                MemberConsent::query()->create([
                    'member_id' => $member->id,
                    'channel' => $channel,
                    'granted' => false,
                    'source' => ConsentSource::StaffRequest,
                    'user_id' => $by->id,
                    'request_via' => $via,
                    'recorded_at' => $now,
                ]);
            }

            return $channels !== [];
        });
    }

    /**
     * Allow Marketing Again (v1.1 `member.html` `act('dnd')`), when the Member has asked staff for marketing again: the
     * channels their standing Do Not Direct Market withdrew are granted again, recorded as a staff request by the staff
     * user. Nothing changes when it no longer stands (the Member opted in again themselves, or it was lifted already).
     *
     * @return list<Channel> the channels given back
     */
    public function lift(Member $member, User $by): array
    {
        return CustomerDatabase::transaction(function () use ($member, $by): array {
            Member::query()->whereKey($member->id)->lockForUpdate()->sole();
            $consents = MemberConsent::query()->where('member_id', $member->id)->latest('recorded_at')->latest('id')->get();

            if (self::standing($consents) === null) {
                return [];
            }

            // The withdrawal itself: the staff request's rows recorded with the latest one.
            $latest = $consents->first();
            $channels = $consents
                ->filter(fn (MemberConsent $consent): bool => $consent->source === ConsentSource::StaffRequest && ! $consent->granted && $consent->recorded_at->equalTo($latest->recorded_at))
                ->map(fn (MemberConsent $consent): Channel => $consent->channel)
                ->unique()
                ->sortBy(fn (Channel $channel): int|false => array_search($channel, Channel::cases(), true))
                ->values()
                ->all();
            $now = now();

            foreach ($channels as $channel) {
                MemberConsent::query()->create([
                    'member_id' => $member->id,
                    'channel' => $channel,
                    'granted' => true,
                    'source' => ConsentSource::StaffRequest,
                    'user_id' => $by->id,
                    'recorded_at' => $now,
                ]);
            }

            return $channels;
        });
    }

    /**
     * The Member's Do Not Direct Market, while it stands: no channel granted, and the latest change a staff request.
     *
     * @param  iterable<MemberConsent>  $consents  the Member's consent history, latest first
     * @return array{via: string, by: string|null, at: string}|null
     */
    public static function standing(iterable $consents): ?array
    {
        $latest = null;
        $current = [];

        foreach ($consents as $consent) {
            $latest ??= $consent;
            $current[$consent->channel->value] ??= $consent;
        }

        $granted = array_filter($current, fn (MemberConsent $consent): bool => $consent->granted);

        if ($latest?->source !== ConsentSource::StaffRequest || $latest->request_via === null || $granted !== []) {
            return null;
        }

        return [
            'via' => $latest->request_via->value,
            'by' => $latest->user_id === null ? null : User::query()->whereKey($latest->user_id)->value('name'),
            'at' => $latest->recorded_at->toIso8601String(),
        ];
    }
}
