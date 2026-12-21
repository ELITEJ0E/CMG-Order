<?php

use App\Customer\Loyalty\PointEntry;
use App\Customer\Members\Member;
use App\Customer\Offers\CannotGiveOffer;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\Offer;
use App\Customer\Offers\OfferIssue;
use App\Customer\Offers\Offers;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Testing\TestResponse;

/*
| Points offers (slice 13g): points for completing the profile in the app (D5, D12), only for the Members its Campaign
| or Automation reached (D11). The points boost was removed before release (D24).
*/

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 10:00 in Kuala Lumpur on 20 October: the business day orderCompleted()'s orders are on.
    $this->travelTo('2026-10-20T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Mei', 'last_name' => 'Tan', 'email' => null, 'birthday' => null, 'gender' => null]);
});

/**
 * Give the offer to the Members, as a Campaign's Broadcast named after it does, and return the Offer Issue's ID.
 */
function giveOffer(Offer $offer, string $campaign, Member ...$members): int
{
    // Each offer is a new Broadcast's: giving again for the same one would do nothing.
    static $broadcastId = 0;
    $source = IssueSource::broadcast(++$broadcastId, $campaign, 1, 1, 'Everyone', now()->subDay(), 1);

    return CurrentTenant::run(3, fn (): int => app(Offers::class)->give($offer, array_map(fn (Member $member): string => $member->id, $members), $source));
}

/**
 * The Member's own edit in the mobile app.
 *
 * @param  array<string, mixed>  $fields
 */
function editInApp(Member $member, array $fields): TestResponse
{
    return test()->patchJson("/api/v1/consumer/members/{$member->id}", $fields, mobileAppHeaders())->assertOk();
}

/** What the incomplete profile in beforeEach() is missing. */
const THE_REST = ['email' => 'mei@example.my', 'birthday' => '1994-03-08', 'gender' => 'female'];

/**
 * @return list<array{string, int, int|null}> each points entry's [kind, points, offer_issue_id], oldest first
 */
function offerEntries(Member $member): array
{
    return CurrentTenant::run(3, fn (): array => PointEntry::query()->where('member_id', $member->id)->orderBy('id')->get()
        ->map(fn (PointEntry $entry): array => [$entry->kind->value, $entry->points, $entry->offer_issue_id])->all());
}

test('a profile offer reaches only incomplete profiles, and counts the complete ones it left out', function () {
    enableLoyalty();
    $complete = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ali', 'last_name' => 'Hassan', ...THE_REST]);

    $issueId = giveOffer(Offer::profile(100, 30), 'Fill in your profile', $this->member, $complete);

    CurrentTenant::run(3, function () use ($issueId) {
        $issue = OfferIssue::query()->findOrFail($issueId);

        expect([$issue->members, $issue->issued, $issue->already_complete])->toBe([2, 1, 1])
            ->and($issue->reached()->pluck('member_id')->all())->toBe([$this->member->id])
            ->and([$issue->starts_on->toDateString(), $issue->ends_on->toDateString()])->toBe(['2026-10-20', '2026-11-18']);
    });
});

test('the Member\'s own edit that completes the profile earns the points once, from the offer that went out last', function () {
    enableLoyalty();
    giveOffer(Offer::profile(100, 30), 'First ask', $this->member);
    $latest = giveOffer(Offer::profile(200, 30), 'Second ask', $this->member);

    editInApp($this->member, ['email' => 'mei@example.my']);
    expect(offerEntries($this->member))->toBe([]);

    editInApp($this->member, ['birthday' => '1994-03-08', 'gender' => 'female']);
    expect(offerEntries($this->member))->toBe([['profile', 200, $latest]]);

    // Clearing a field and filling it in again earns nothing more (D12).
    editInApp($this->member, ['email' => null]);
    editInApp($this->member, ['email' => 'mei.tan@example.my']);

    expect(offerEntries($this->member))->toBe([['profile', 200, $latest]])
        ->and(ledger($this->member))->toBe([['profile', 200, 200, null]]);
});

test('staff completing the profile earns nothing, nor does a Member the offer did not reach (D7, D11)', function () {
    enableLoyalty();
    $tenant = Tenant::query()->findOrFail(3);
    $other = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ali', 'last_name' => 'Hassan']);
    giveOffer(Offer::profile(100, 30), 'Fill in your profile', $this->member);

    signInToTenant($tenant, ['support']);
    $this->put("/members/{$this->member->id}", ['phone' => $this->member->phone, 'first_name' => 'Mei', 'last_name' => 'Tan', ...THE_REST])
        ->assertSessionHasNoErrors();
    editInApp($other, THE_REST);

    expect(offerEntries($this->member))->toBe([])->and(offerEntries($other))->toBe([]);
});

test('an offer past its days gives nothing, and nothing is earned while loyalty is off', function () {
    enableLoyalty();
    giveOffer(Offer::profile(100, 3), 'Fill in your profile', $this->member);
    $this->travelTo('2026-10-23T02:00:00Z');

    editInApp($this->member, THE_REST);
    expect(offerEntries($this->member))->toBe([]);

    $late = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ali', 'last_name' => 'Hassan']);
    giveOffer(Offer::profile(100, 3), 'Fill in your profile again', $late);
    enableLoyalty(['enabled' => false], since: '2026-10-23T01:00:00Z');

    editInApp($late, THE_REST);
    expect(offerEntries($late))->toBe([]);
});

test('a points offer cannot be given while loyalty is off (D17)', function () {
    expect(fn () => giveOffer(Offer::profile(100, 30), 'Fill in your profile', $this->member))
        ->toThrow(CannotGiveOffer::class);
});

test('the app shows profile points with the Campaign\'s name, and lists the Member\'s open offers', function () {
    enableLoyalty();
    $profile = giveOffer(Offer::profile(100, 30), 'Fill in your profile', $this->member);

    expect(appGet("members/{$this->member->id}/offers")->assertOk()->json('data'))->toBe([
        ['offer_id' => $profile, 'kind' => 'profile', 'name' => 'Fill in your profile', 'points' => 100, 'starts_on' => '2026-10-20', 'ends_on' => '2026-11-18', 'used' => false],
    ]);

    deliver(paid($this->member, 3190));
    editInApp($this->member, THE_REST);

    expect(appGet("members/{$this->member->id}/points")->assertOk()->json('data'))->sequence(
        fn ($entry) => $entry->kind->toBe('profile')->points->toBe(100)->offer_name->toBe('Fill in your profile'),
        fn ($entry) => $entry->kind->toBe('earn')->offer_name->toBeNull(),
    )->and(appGet("members/{$this->member->id}/offers")->json('data.*.used'))->toBe([true]);
});
