<?php

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Customer\Vouchers\WhoCanUse;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\Rules;
use App\Segments\SaveSegment;
use App\Segments\Segment;
use App\Segments\SegmentMembership;
use App\Segments\SegmentRun;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Who Can Use It (voucher builder V3; CDP prototype v1.1 `voucher-builder.html:265-269`): a Voucher for all Members, or
| for the Members on some of the programme's tiers or in some Segments, now. The CDP checks it when the app holds a
| copy and lists the Wallet, leaves the others out of an issue and counts them, and shows the shop's Reward as not
| available to them. Test copies skip it.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday 27 October 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    enableLoyalty();
    $this->mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
    $this->ali = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456780', 'first_name' => 'Ali']);
    // Mei is Gold; Ali has no tier recorded yet, so is on the first, Bronze.
    whoOnTier($this->mei, 'GOLD');
});

function whoOnTier(Member $member, string $tier): void
{
    CurrentTenant::run(3, fn () => MemberPoints::query()->updateOrCreate(['member_id' => $member->id], ['tier' => $tier]));
}

/**
 * A Segment of the Tenant's, whose last run, today, had these Members in it.
 */
function whoSegment(string $name, Member ...$members): Segment
{
    $user = User::factory()->for(Tenant::query()->findOrFail(3))->create();

    return CurrentTenant::run(3, function () use ($name, $members, $user): Segment {
        $segment = app(SaveSegment::class)->create($name, null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]]), $user);

        SegmentRun::query()->create([
            'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'as_of_date' => '2026-10-26',
            'members' => count($members), 'entered' => count($members), 'exited' => 0, 'ran_at' => now(),
        ]);

        foreach ($members as $member) {
            SegmentMembership::query()->create([
                'segment_id' => $segment->id, 'member_id' => $member->id, 'entered_on' => '2026-10-26', 'entered_version_id' => $segment->latestVersion->id,
            ]);
        }

        return $segment;
    });
}

/**
 * A live Voucher for the given Members: RM5 off any bill.
 *
 * @param  list<string>|list<int>  $list  tier codes or Segment IDs
 */
function whoVoucherFor(WhoCanUse $who, array $list = []): Voucher
{
    return makeVoucher([
        'status' => VoucherStatus::Active,
        'who_can_use' => $who,
        'tier_codes' => $who === WhoCanUse::Tiers ? $list : null,
        'segment_ids' => $who === WhoCanUse::Segments ? $list : null,
    ]);
}

/**
 * A copy of the Voucher in the Member's Wallet, whoever it is for now: as one given before the rule changed, or a test
 * copy (Send to Test Members).
 */
function whoCopy(Voucher $voucher, Member $member, bool $test = false): MemberVoucher
{
    return CurrentTenant::run(3, function () use ($voucher, $member, $test): MemberVoucher {
        $rule = $voucher->only(['who_can_use', 'tier_codes', 'segment_ids']);
        $voucher->forceFill(['who_can_use' => WhoCanUse::All, 'tier_codes' => null, 'segment_ids' => null])->save();
        $copy = app(VoucherWallets::class)->addCopy($voucher, $member->id, IssueSource::test(1));
        $voucher->forceFill($rule)->save();
        $copy->forceFill(['test' => $test])->save();

        return $copy;
    });
}

function whoHold(Member $member, Voucher $voucher): TestResponse
{
    return appPost('vouchers/reservations', [
        'member_id' => $member->id, 'voucher_id' => $voucher->id, 'order_id' => (string) Str::uuid(),
        'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 5000,
    ]);
}

/**
 * A Voucher as staff save it, for all Members unless said otherwise.
 *
 * @return array<string, mixed>
 */
function whoVoucher(array $overrides = []): array
{
    return ['name' => 'Tea time', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'distribution' => 'catalogue', 'order_types' => ['dine_in', 'pickup', 'delivery'], ...$overrides];
}

test('staff choose who can use a Voucher: all Members by default, or at least one tier or one Segment', function () {
    signInToTenant($this->tenant, ['marketer']);
    $lapsing = whoSegment('Lapsing');

    $this->post('/vouchers', whoVoucher(['name' => 'Everyone']))->assertSessionHasNoErrors();
    $this->post('/vouchers', whoVoucher(['name' => 'Gold and up', 'who_can_use' => 'tiers', 'tier_codes' => ['GOLD', 'PLATINUM'], 'segment_ids' => [$lapsing->id]]))->assertSessionHasNoErrors();
    $this->post('/vouchers', whoVoucher(['name' => 'Lapsing', 'who_can_use' => 'segments', 'segment_ids' => [(string) $lapsing->id], 'tier_codes' => ['GOLD']]))->assertSessionHasNoErrors();

    $terms = fn (string $name): array => CurrentTenant::run(3, fn () => Voucher::query()->where('name', $name)->sole()->terms()->toArray());
    expect(array_intersect_key($terms('Everyone'), array_flip(['who_can_use', 'tier_codes', 'segment_ids'])))->toBe(['who_can_use' => 'all', 'tier_codes' => null, 'segment_ids' => null])
        ->and(array_intersect_key($terms('Gold and up'), array_flip(['who_can_use', 'tier_codes', 'segment_ids'])))->toBe(['who_can_use' => 'tiers', 'tier_codes' => ['GOLD', 'PLATINUM'], 'segment_ids' => null])
        ->and(array_intersect_key($terms('Lapsing'), array_flip(['who_can_use', 'tier_codes', 'segment_ids'])))->toBe(['who_can_use' => 'segments', 'tier_codes' => null, 'segment_ids' => [$lapsing->id]]);

    $this->post('/vouchers', whoVoucher(['who_can_use' => 'tiers', 'tier_codes' => []]))->assertSessionHasErrors(['tier_codes' => 'Choose at least one tier.']);
    $this->post('/vouchers', whoVoucher(['who_can_use' => 'segments']))->assertSessionHasErrors(['segment_ids' => 'Choose at least one segment.']);
    $this->post('/vouchers', whoVoucher(['who_can_use' => 'tiers', 'tier_codes' => ['DIAMOND']]))->assertSessionHasErrors('tier_codes.0');
    $this->post('/vouchers', whoVoucher(['who_can_use' => 'segments', 'segment_ids' => [$lapsing->id + 100]]))->assertSessionHasErrors('segment_ids');
    $this->post('/vouchers', whoVoucher(['who_can_use' => 'staff']))->assertSessionHasErrors('who_can_use');
});

test('the builder lists the tiers and Segments, each with its Members now; once issued there is nothing to choose', function () {
    signInToTenant($this->tenant, ['marketer']);
    $lapsing = whoSegment('Lapsing', $this->mei, $this->ali);
    $archived = whoSegment('Old', $this->ali);
    CurrentTenant::run(3, fn () => $archived->forceFill(['archived_at' => now()])->save());
    // Saved, but not run yet: no one is in it, which the builder says.
    $new = CurrentTenant::run(3, fn () => app(SaveSegment::class)->create('Zest', null, Rules::parse(['all' => [['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']]]]), User::factory()->for($this->tenant)->create()));
    $voucher = whoVoucherFor(WhoCanUse::Segments, [$archived->id]);

    $this->get('/vouchers/create')->assertInertia(fn ($page) => $page
        ->where('audience.members', 2)
        ->where('audience.tiers', [
            ['code' => 'BRONZE', 'name' => 'Bronze', 'members' => 1], ['code' => 'SILVER', 'name' => 'Silver', 'members' => 0],
            ['code' => 'GOLD', 'name' => 'Gold', 'members' => 1], ['code' => 'PLATINUM', 'name' => 'Platinum', 'members' => 0],
        ])
        ->where('audience.segments', [
            ['id' => $lapsing->id, 'name' => 'Lapsing', 'members' => 2, 'archived' => false],
            ['id' => $new->id, 'name' => 'Zest', 'members' => null, 'archived' => false],
        ]));

    // A Segment archived since is still listed for the Voucher that names it, marked, with its last run's Members, to be taken off.
    $this->get("/vouchers/{$voucher->id}/edit")->assertInertia(fn ($page) => $page
        ->where('audience.segments', [
            ['id' => $lapsing->id, 'name' => 'Lapsing', 'members' => 2, 'archived' => false],
            ['id' => $new->id, 'name' => 'Zest', 'members' => null, 'archived' => false],
            ['id' => $archived->id, 'name' => 'Old', 'members' => 1, 'archived' => true],
        ])
        ->where('voucher.who', ['kind' => 'segments', 'names' => ['Old']]));

    whoCopy($voucher, $this->ali);
    $this->get("/vouchers/{$voucher->id}/edit")->assertInertia(fn ($page) => $page->where('audience', null));
});

test('a Member not on the Voucher\'s tiers now cannot hold it, and the Wallet says so; a test copy still can', function () {
    $voucher = whoVoucherFor(WhoCanUse::Tiers, ['GOLD']);
    whoCopy($voucher, $this->mei);
    whoCopy($voucher, $this->ali);

    whoHold($this->mei, $voucher)->assertCreated();
    whoHold($this->ali, $voucher)->assertStatus(422)->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'member_not_eligible']);
    appGet("members/{$this->ali->id}/vouchers", ['outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 5000])
        ->assertJsonPath('data.0.applicable', false)
        ->assertJsonPath('data.0.not_applicable_reason', 'member_not_eligible');

    // Ali reaches Gold: he can use it now.
    whoOnTier($this->ali, 'GOLD');
    appGet("members/{$this->ali->id}/vouchers", ['outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 5000])->assertJsonPath('data.0.applicable', true);

    // A test copy (Send to Test Members) skips the rule.
    whoOnTier($this->ali, 'SILVER');
    $tested = whoVoucherFor(WhoCanUse::Tiers, ['PLATINUM']);
    whoCopy($tested, $this->ali, test: true);
    whoHold($this->ali, $tested)->assertCreated();
});

test('a Segment\'s Voucher is for the Members in it now: an issue leaves the rest out and counts them, and one who left cannot use it', function () {
    $lapsing = whoSegment('Lapsing', $this->mei);
    $voucher = whoVoucherFor(WhoCanUse::Segments, [$lapsing->id]);

    $issue = CurrentTenant::run(3, fn (): array => app(VoucherWallets::class)->issue(
        $voucher->id, [$this->mei->id, $this->ali->id], IssueSource::automationRun(1, 'Lapsing nudge'), true,
    ));

    expect([$issue['issued'], $issue['not_eligible'], $issue['at_limit'], $issue['skipped']])->toBe([1, 1, 0, [$this->ali->id]])
        ->and(CurrentTenant::run(3, fn () => MemberVoucher::query()->where('voucher_id', $voucher->id)->pluck('member_id')->all()))->toBe([$this->mei->id]);

    signInToTenant($this->tenant, ['marketer']);
    $this->get("/vouchers/{$voucher->id}?tab=issues")->assertInertia(fn ($page) => $page
        ->where('issues.0.notEligible', 1)
        ->where('voucher.who', ['kind' => 'segments', 'names' => ['Lapsing']]));

    // Mei left the Segment at its next run.
    CurrentTenant::run(3, fn () => SegmentMembership::query()->where('member_id', $this->mei->id)->update(['exited_on' => '2026-10-27']));
    whoHold($this->mei, $voucher)->assertStatus(422)->assertJson(['reason' => 'member_not_eligible']);
});

test('a Reward, a referral or a tier reward gives no copy to a Member the Voucher is not for', function () {
    $voucher = whoVoucherFor(WhoCanUse::Tiers, ['GOLD']);

    expect(fn () => CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addCopy($voucher, $this->ali->id, IssueSource::referral('referrer', $voucher->id))))
        ->toThrow(CannotIssueVoucher::class, 'The Member is not among those who can use that Voucher.');
    CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addCopy($voucher, $this->mei->id, IssueSource::referral('referrer', $voucher->id)));
});

test('the shop shows a Reward whose Voucher the Member cannot use as not for them, and refuses the exchange', function () {
    $voucher = whoVoucherFor(WhoCanUse::Tiers, ['GOLD']);
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $voucher->id, 'name' => 'Gold treat', 'points' => 1, 'active' => true, 'created_by' => 1]));
    deliver(paid($this->mei, 10000));
    deliver(paid($this->ali, 10000));
    whoOnTier($this->mei, 'GOLD');
    whoOnTier($this->ali, 'BRONZE');

    appGet('rewards', ['member_id' => $this->ali->id])->assertJsonPath('data.0.member_not_eligible', true)->assertJsonPath('data.0.sold_out', false);
    appGet('rewards', ['member_id' => $this->mei->id])->assertJsonPath('data.0.member_not_eligible', false);
    appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->ali->id])->assertStatus(409)->assertJson(['code' => 'reward_not_for_member']);
    appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->mei->id])->assertCreated();
});

test('the builder keeps a stored Voucher\'s 45 days, a Bonus Points Minimum Spend and Copies per Member (V1, V8)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $days = makeVoucher(['validity' => 'days', 'validity_days' => 45]);
    $bonus = makeVoucher(['kind' => 'bonus_points', 'discount_type' => null, 'amount' => null, 'points_multiplier' => 200, 'min_spend' => 3000, 'cap_per_member' => 2]);

    $this->get("/vouchers/{$days->id}/edit")->assertInertia(fn ($page) => $page->where('voucher.validity', ['mode' => 'days', 'days' => 45])->where('voucher.caps.perMember', null));
    $this->get("/vouchers/{$bonus->id}/edit")->assertInertia(fn ($page) => $page
        ->where('voucher.terms.kind', 'bonus_points')
        ->where('voucher.terms.min_spend', 3000)
        ->where('voucher.caps.perMember', 2));
});
