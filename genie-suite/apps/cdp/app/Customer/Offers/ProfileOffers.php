<?php

namespace App\Customer\Offers;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use Illuminate\Database\Query\Builder;

/**
 * Points for completing the profile (slice 13g, D5–D7, D12): a Member a profile offer reached earns its points when
 * their own edit in the app completes their profile within its days. Once per Member, ever, whichever offer: the
 * database refuses a second profile entry.
 */
final readonly class ProfileOffers
{
    public function __construct(private PointsLedger $ledger) {}

    /**
     * Gives the points of the open profile offer that reached the Member and went out last, if there is one. Runs in
     * the edit's transaction, once the edit has completed the profile. Nothing while loyalty is off.
     */
    public function completed(Member $member): ?PointEntry
    {
        if (! ProgrammeVersion::current()->enabled) {
            return null;
        }

        $today = BusinessDay::today()->toDateString();
        $offer = OfferIssue::query()
            ->where('offer', OfferKind::Profile)
            ->where('starts_on', '<=', $today)
            ->where('ends_on', '>=', $today)
            ->whereExists(fn (Builder $query) => $query->from('offer_members')
                ->whereColumn('offer_members.offer_issue_id', 'offer_issues.id')
                ->where('offer_members.member_id', $member->id))
            ->latest('issued_at')
            ->latest('id')
            ->first();

        if ($offer === null) {
            return null;
        }

        $account = MemberPoints::lockFor($member->id);

        if (self::earned($member->id)) {
            return null;
        }

        return $this->ledger->profile($account, $offer);
    }

    /**
     * Whether the Member has earned profile points, from any offer.
     */
    public static function earned(string $memberId): bool
    {
        return PointEntry::query()->where('member_id', $memberId)->where('kind', PointKind::Profile)->exists();
    }
}
