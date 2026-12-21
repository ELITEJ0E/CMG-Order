<?php

namespace App\Customer\Offers;

use App\Customer\BusinessDay;
use App\Customer\Members\Member;
use Illuminate\Database\Query\Builder;

/**
 * A Member's open points offers, as the mobile app lists them (slice 13g, D22): those that reached them and are within
 * their days. A profile offer is listed while the profile is incomplete, or once its points were earned; a profile
 * completed some other way can earn nothing.
 */
final class MemberOffers
{
    /**
     * @return list<MemberOffer> the one that went out last first
     */
    public static function open(Member $member): array
    {
        $today = BusinessDay::today()->toDateString();
        $issues = OfferIssue::query()
            ->where('offer', OfferKind::Profile)
            ->where('starts_on', '<=', $today)
            ->where('ends_on', '>=', $today)
            ->whereExists(fn (Builder $query) => $query->from('offer_members')
                ->whereColumn('offer_members.offer_issue_id', 'offer_issues.id')
                ->where('offer_members.member_id', $member->id))
            ->latest('issued_at')
            ->latest('id')
            ->get();
        $earned = ProfileOffers::earned($member->id);

        // A profile completed some other way, by staff, can earn nothing, so its offers are no longer listed.
        if (! $earned && $member->isProfileComplete()) {
            return [];
        }

        return $issues->map(fn (OfferIssue $issue): MemberOffer => new MemberOffer($issue, $earned))->values()->all();
    }
}
