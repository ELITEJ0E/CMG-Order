<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\ConsumerClient;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Members\SelfService;
use App\Customer\Offers\MemberOffers;
use App\Http\Api\RespondsWithProblem;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A signed-in Member's own account (K2, K3, slice 13c), the mobile app's only (R1): their profile, consent and loyalty
 * standing, their Points Ledger, and their open points offers (slice 13g). What they change is recorded as done in the
 * app.
 */
#[Group('Account', 'A signed-in Member\'s own account, for the mobile app\'s backend only (the mini program gets `403 account_app_only`): their profile, consent and loyalty standing, their points history, and their open points offers. Name the Member by the `sub` of their Member Token. What they change is recorded as done in the app.', weight: 2)]
final class AccountController
{
    /** The points history comes this many to a page. */
    private const PER_PAGE = 20;

    /**
     * Show the Member's account
     *
     * Their profile, whether they consent to marketing on each channel now, and their loyalty
     * standing, the same as Sign-in answers.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function show(string $member): AccountResource
    {
        return new AccountResource(SignedInMember::find($member));
    }

    /**
     * Edit the Member's profile
     *
     * Changes the fields sent, and leaves the rest; `null` clears one. The phone is not the Member's to change: staff
     * change it. The edit is on the Member's audit trail, as done in the caller's channel. Answers the account.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function update(string $member, UpdateAccountRequest $request, SelfService $selfService): AccountResource
    {
        $member = SignedInMember::find($member);

        return new AccountResource($selfService->updateProfile($member, $request->validated(), ConsumerClient::of($request)->consentSource()));
    }

    /**
     * Change the Member's consent
     *
     * Records the Member's consent on each channel sent, with the caller's channel as its source; a channel whose
     * consent does not change records nothing. Email may be granted before the profile has an email. Answers the account.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function consent(string $member, ConsentRequest $request, SelfService $selfService): AccountResource
    {
        $member = SignedInMember::find($member);
        $selfService->setConsent($member, $request->consent(), ConsumerClient::of($request)->consentSource());

        return new AccountResource($member);
    }

    /**
     * List the Member's points history
     *
     * Every change to their points, newest first, 20 to a page. Pass `meta.next_cursor` as `cursor` for the next.
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[QueryParameter('cursor', 'From the previous page\'s `meta.next_cursor`.', type: 'string')]
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function points(string $member): AnonymousResourceCollection
    {
        $member = SignedInMember::find($member);

        return PointsHistoryEntryResource::collection(
            PointEntry::query()->with('offerIssue:id,source_name')->where('member_id', $member->id)->orderByDesc('id')->cursorPaginate(self::PER_PAGE),
        );
    }

    /**
     * List the Member's points offers
     *
     * The points offers open to them today, the one that went out last first: `profile`, points for completing their
     * profile (first name, last name, email, birthday and gender) here in the app. A profile offer is listed while
     * their profile is incomplete, or once it was earned (`used`).
     *
     * @param  string  $member  The `sub` of the customer's Member Token.
     */
    #[RespondsWithProblem(404, 'member_not_found', 'The Tenant has no Member with this `member_id`.')]
    public function offers(string $member): AnonymousResourceCollection
    {
        return MemberOfferResource::collection(MemberOffers::open(SignedInMember::find($member)));
    }
}
