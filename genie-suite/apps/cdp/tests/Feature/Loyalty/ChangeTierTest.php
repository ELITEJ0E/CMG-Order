<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\TierChange;
use App\Customer\Loyalty\TierChangeReason;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Change Tier (CDP HITL 62): staff move a Member to another of the programme's tiers, with a reason. The tier counts
| as reached today, for 12 months; an order whose 12 months reach a higher tier still moves them up. Kept on the
| Member's tier history only, not in the Change Log (HITL 64).
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

function tierAccount(Member $member): MemberPoints
{
    return CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $member->id)->sole());
}

/**
 * @return list<array{0: string|null, 1: string, 2: string}>
 */
function tierHistory(Member $member): array
{
    return CurrentTenant::run(3, fn (): array => TierChange::query()->where('member_id', $member->id)->orderBy('id')->get()
        ->map(fn (TierChange $change): array => [$change->from_tier, $change->to_tier, $change->reason->value])->all());
}

test('support move a Member to another tier with a reason: reached today for 12 months, recorded with who and why', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000, ['business_date' => '2026-11-26']));
    $user = signInToTenant($this->tenant, ['support']);

    $this->put("/members/{$this->member->id}/tier", ['tier' => 'GOLD', 'note' => '  Complaint goodwill  '])
        ->assertSessionHasNoErrors()
        ->assertRedirect("/members/{$this->member->id}")
        ->assertSessionHas('status', 'Tier changed to Gold and logged.');

    $account = tierAccount($this->member);
    expect($account->tier)->toBe('GOLD')
        ->and($account->tier_reached_on->toDateString())->toBe('2026-11-26')
        ->and($account->tier_review_on->toDateString())->toBe('2027-11-26')
        ->and(array_slice(tierHistory($this->member), -1))->toBe([['BRONZE', 'GOLD', 'staff']]);

    $change = CurrentTenant::run(3, fn () => TierChange::query()->where('reason', TierChangeReason::Staff)->sole());
    expect($change->user_id)->toBe($user->id)->and($change->note)->toBe('Complaint goodwill');

    // On the Member's tier history only: the Change Log keeps settings and offers, not one Member's record (HITL 64).
    expect(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->count()))->toBe(0);

    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page->where('points.tier', ['code' => 'GOLD', 'name' => 'Gold']));
});

test('the profile lists the tiers, lowest first, and the one their qualifying points reach', function () {
    enableLoyalty();
    deliver(paid($this->member, 60000, ['business_date' => '2026-11-26']));
    signInToTenant($this->tenant, ['support']);

    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page
        ->where('points.tiers', [
            ['code' => 'BRONZE', 'name' => 'Bronze'],
            ['code' => 'SILVER', 'name' => 'Silver'],
            ['code' => 'GOLD', 'name' => 'Gold'],
            ['code' => 'PLATINUM', 'name' => 'Platinum'],
        ])
        ->where('points.tierByPoints', 'SILVER'));
});

test('moved down below what their 12 months reach, their next order moves them back up', function () {
    enableLoyalty();
    deliver(paid($this->member, 60000, ['business_date' => '2026-11-26']));
    signInToTenant($this->tenant, ['support']);

    $this->put("/members/{$this->member->id}/tier", ['tier' => 'BRONZE', 'note' => 'Tested the review'])->assertSessionHasNoErrors();
    expect(tierAccount($this->member)->tier)->toBe('BRONZE');

    deliver(paid($this->member, 1000, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-11-26']));

    expect(tierAccount($this->member)->tier)->toBe('SILVER')
        ->and(array_slice(tierHistory($this->member), -2))->toBe([['SILVER', 'BRONZE', 'staff'], ['BRONZE', 'SILVER', 'reached']]);
});

test('a tier the programme has not, or the one they have, is refused and changes nothing', function (array $input, string $error) {
    enableLoyalty();
    deliver(paid($this->member, 5000, ['business_date' => '2026-11-26']));
    signInToTenant($this->tenant, ['admin']);
    $before = tierHistory($this->member);

    $this->put("/members/{$this->member->id}/tier", $input)->assertSessionHasErrors($error);

    expect(tierHistory($this->member))->toBe($before)
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->count()))->toBe(0);
})->with([
    'not a tier' => [['tier' => 'DIAMOND', 'note' => 'Nope'], 'tier'],
    'the same tier' => [['tier' => 'BRONZE', 'note' => 'Again'], 'tier'],
    'no reason' => [['tier' => 'GOLD', 'note' => '   '], 'note'],
]);

test('tiers cannot change while the loyalty programme is off, and the profile offers none', function () {
    signInToTenant($this->tenant, ['support']);

    $this->put("/members/{$this->member->id}/tier", ['tier' => 'GOLD', 'note' => 'Off'])
        ->assertSessionHasErrors(['tier' => 'Tiers are off while the loyalty programme is off.']);
    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page->where('points.tiers', []));
});

test('only staff who adjust points may change a tier', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['analyst']);

    $this->put("/members/{$this->member->id}/tier", ['tier' => 'GOLD', 'note' => 'Nope'])->assertForbidden();
});
