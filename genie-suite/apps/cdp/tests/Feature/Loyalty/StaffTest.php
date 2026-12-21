<?php

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralTerms;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

/**
 * The settings form as the page sends it: the defaults (P1), turned on, with these changes.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function programmeForm(array $changes = []): array
{
    return [...ProgrammeVersion::DEFAULTS, 'enabled' => true, ...$changes];
}

/**
 * @return list<ProgrammeVersion>
 */
function versions(): array
{
    return CurrentTenant::run(3, fn (): array => ProgrammeVersion::query()->orderBy('version')->get()->all());
}

test('admins and marketers configure loyalty; support and analysts do not see it', function (string $role, bool $allowed) {
    signInToTenant($this->tenant, [$role]);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.loyalty', $allowed));
    $this->get('/loyalty')->assertStatus($allowed ? 200 : 403);
    $this->put('/loyalty', programmeForm())->assertStatus($allowed ? 302 : 403);
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('before anything is saved, the page shows the defaults, off, and no history', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->component('Loyalty/Settings')
        ->where('programme.enabled', false)
        ->where('programme.points_per_ringgit', '1.00')
        ->where('programme.tiers.1', ['code' => 'SILVER', 'name' => 'Silver', 'from_points' => 500, 'multiplier_bp' => 12500, 'reward_up' => null, 'reward_birthday' => null, 'reward_monthly' => null, 'perk' => null])
        ->where('programme.expiry_months', 12)
        ->where('tierMembers', ['BRONZE' => 1, 'SILVER' => 0, 'GOLD' => 0, 'PLATINUM' => 0])
        ->where('history', []));
});

test('each tier counts its Members: no tier recorded is the first, a tier no longer offered waits for its review', function () {
    signInToTenant($this->tenant, ['marketer']);
    Tenant::factory()->create(['id' => 4]);
    Member::factory()->create(['tenant_id' => 4]);
    $members = Member::factory()->count(4)->create(['tenant_id' => 3]);
    CurrentTenant::run(3, function () use ($members): void {
        foreach ([[0, 'BRONZE'], [1, 'GOLD'], [2, 'GOLD'], [3, 'DIAMOND']] as [$index, $tier]) {
            MemberPoints::query()->create(['member_id' => $members[$index]->id, 'tier' => $tier]);
        }
    });
    anonymise($members[2]);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page->where('tierMembers', ['BRONZE' => 2, 'SILVER' => 0, 'GOLD' => 1, 'PLATINUM' => 0]));
});

test('the points and the tiers each have an edit page with the whole programme; no other part does', function () {
    signInToTenant($this->tenant, ['marketer']);

    foreach (['points', 'tiers'] as $part) {
        $this->get("/loyalty/edit/{$part}")->assertInertia(fn ($page) => $page
            ->component('Loyalty/Edit')
            ->where('part', $part)
            ->where('programme.tiers.0.code', 'BRONZE')
            ->where('maxTiers', 6));
    }

    $this->get('/loyalty/edit/expiry')->assertNotFound();
});

test('saving makes a new version with who saved it; saving the same settings again makes none', function () {
    $user = signInToTenant($this->tenant, ['marketer']);

    $this->put('/loyalty', programmeForm())->assertRedirect('/loyalty')->assertSessionHas('status', 'Loyalty settings saved.');
    $this->put('/loyalty', programmeForm(['points_per_ringgit' => '1.5', 'expiry_months' => null]))->assertSessionHasNoErrors();
    $this->put('/loyalty', programmeForm(['points_per_ringgit' => '1.50', 'expiry_months' => null]))->assertSessionHasNoErrors();

    expect(array_map(fn (ProgrammeVersion $version) => [$version->version, $version->points_per_ringgit, $version->expiry_months, $version->user_id], versions()))
        ->toBe([[1, '1.00', 12, $user->id], [2, '1.50', null, $user->id]]);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('programme.points_per_ringgit', '1.50')
        ->where('history.0', ['version' => 2, 'enabled' => true, 'changed' => ['points_per_ringgit', 'expiry_months'], 'by' => $user->name, 'at' => '2026-10-21T02:00:00+00:00', 'startsOn' => '2026-10-21', 'status' => 'started'])
        ->where('history.1.changed', ['enabled']));
});

test('turning points-to-cash on is a new version, shown in the history', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->put('/loyalty', programmeForm())->assertSessionHasNoErrors();

    $this->put('/loyalty', programmeForm(['points_to_cash' => true]))->assertSessionHasNoErrors();

    expect(array_map(fn (ProgrammeVersion $version) => $version->points_to_cash, versions()))->toBe([false, true]);
    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('programme.points_to_cash', true)
        ->where('history.0.changed', ['points_to_cash']));
    $this->put('/loyalty', programmeForm(['points_to_cash' => 'yes']))->assertSessionHasErrors('points_to_cash');
});

test('a saved programme earns from the next order', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->travelTo('2026-10-21T01:00:00Z');
    $this->put('/loyalty', programmeForm())->assertSessionHasNoErrors();
    $this->travelTo('2026-10-21T02:00:00Z');

    deliver(paid($this->member, 5000, ['completed_at' => '2026-10-21T01:30:00Z']));

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-1']]);
});

test('settings are refused when they do not make sense', function (array $changes, string $field) {
    signInToTenant($this->tenant, ['marketer']);

    $this->put('/loyalty', programmeForm($changes))->assertSessionHasErrors($field);

    expect(versions())->toBe([]);
})->with(function (): array {
    [$bronze, $silver, $gold, $platinum] = ProgrammeVersion::DEFAULTS['tiers'];
    $more = array_map(fn (int $n): array => ['code' => "T{$n}", 'name' => "T{$n}", 'from_points' => 10_000 * $n, 'multiplier_bp' => 30000], [1, 2, 3]);

    return [
        'no tiers' => [['tiers' => []], 'tiers'],
        'seven tiers' => [['tiers' => [$bronze, $silver, $gold, $platinum, ...$more]], 'tiers'],
        'the first tier above 0 points' => [['tiers' => [['from_points' => 1] + $bronze, $silver]], 'tiers.0.from_points'],
        'thresholds not ascending' => [['tiers' => [$bronze, $gold, $silver]], 'tiers.2.from_points'],
        'a multiplier lower than the tier before' => [['tiers' => [$bronze, ['multiplier_bp' => 9000] + $silver]], 'tiers.1.multiplier_bp'],
        'a lowercase code' => [['tiers' => [['code' => 'bronze'] + $bronze]], 'tiers.0.code'],
        'two tiers with one name' => [['tiers' => [$bronze, ['name' => 'BRONZE'] + $silver]], 'tiers.1.name'],
        'a rate with three decimals' => [['points_per_ringgit' => '1.125'], 'points_per_ringgit'],
        'a zero rate' => [['points_per_ringgit' => '0'], 'points_per_ringgit'],
        'expiry of zero months' => [['expiry_months' => 0], 'expiry_months'],
        'a unit worth nothing' => [['redemption_unit' => 0], 'redemption_unit'],
    ];
});

test('the Member profile shows their points and lets support adjust them', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000));
    signInToTenant($this->tenant, ['support']);

    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page
        ->where('can.adjustPoints', true)
        ->where('points.enabled', true)
        ->where('points.balance', 50)
        ->where('points.available', 50)
        ->where('points.tier', ['code' => 'BRONZE', 'name' => 'Bronze'])
        ->where('points.nextTier', ['name' => 'Silver', 'pointsToGo' => 450])
        ->where('points.expiring', ['points' => 50, 'on' => '2027-10-20'])
        ->where('points.entries.total', 1)
        ->where('points.entries.latest.0.kind', 'earn')
        ->where('points.entries.latest.0.posOrderId', 'ORD-1'));
});

test('staff adjust a Member\'s points with a reason from the list, and the entry records who did it', function () {
    enableLoyalty();
    deliver(paid($this->member, 5000));
    $user = signInToTenant($this->tenant, ['support']);

    $this->post("/members/{$this->member->id}/points", ['points' => 25, 'note' => 'Points missed on an offline order'])
        ->assertRedirect("/members/{$this->member->id}")->assertSessionHas('status', 'Points adjusted.');
    $this->post("/members/{$this->member->id}/points", ['points' => -75, 'note' => 'Duplicate points reversed'])->assertSessionHasNoErrors();

    expect(ledger($this->member))->toBe([['earn', 50, 50, 'ORD-1'], ['adjust', 25, 75, null], ['adjust', -75, 0, null]])
        ->and(CurrentTenant::run(3, fn () => PointEntry::query()->where('kind', 'adjust')->orderBy('id')->get(['user_id', 'note'])->toArray()))
        ->toBe([['user_id' => $user->id, 'note' => 'Points missed on an offline order'], ['user_id' => $user->id, 'note' => 'Duplicate points reversed']]);

    $this->get("/members/{$this->member->id}")->assertInertia(fn ($page) => $page
        ->where('points.entries.latest.0.by', $user->name)
        ->where('points.entries.latest.0.note', 'Duplicate points reversed'));
});

test('an adjustment is refused without a reason from the list, as zero, or taking more than the Member can spend', function (array $input, string $field) {
    enableLoyalty();
    deliver(paid($this->member, 5000));
    signInToTenant($this->tenant, ['admin']);

    $this->post("/members/{$this->member->id}/points", $input)->assertSessionHasErrors($field);

    expect(count(ledger($this->member)))->toBe(1);
})->with([
    [['points' => 10, 'note' => ''], 'note'],
    [['points' => 10, 'note' => 'Birthday treat'], 'note'],
    [['points' => 0, 'note' => 'Other'], 'points'],
    [['points' => 1.5, 'note' => 'Other'], 'points'],
    [['points' => 1_000_001, 'note' => 'Other'], 'points'],
    [['points' => -51, 'note' => 'Other'], 'points'],
]);

test('only roles that adjust points see the form or may post it', function (string $role) {
    signInToTenant($this->tenant, [$role]);

    $this->post("/members/{$this->member->id}/points", ['points' => 10, 'note' => 'Other'])->assertForbidden();
})->with(['marketer', 'analyst']);

test('a Member of another Tenant\'s points cannot be adjusted', function () {
    $other = Member::factory()->create();
    signInToTenant($this->tenant, ['support']);

    $this->post("/members/{$other->id}/points", ['points' => 10, 'note' => 'Other'])->assertNotFound();
});

test('Related Reward Pages say what the referral rules and the reward Automations give, and open each (LR-15)', function () {
    $this->user = signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher(['name' => 'Birthday cake']);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('related.referrals', ['saved' => false, 'enabled' => false, 'referrerReward' => null, 'memberReward' => null, 'checks' => ['phone', 'device']])
        ->where('related.birthday', ['id' => null, 'name' => null, 'voucherId' => null, 'on' => false, 'href' => '/automations/build?trigger=birthday'])
        ->where('related.profile.href', '/automations/build?trigger=profile_completed')
        ->missing('related.voucherIds'));

    CurrentTenant::run(3, fn () => app(Referrals::class)->save(ReferralTerms::fromArray([
        ...app(Referrals::class)->terms()->toArray(),
        'enabled' => true,
        'member_reward' => ['kind' => 'voucher', 'voucher_id' => $voucher->id, 'points' => null],
    ]), $this->user->id));
    $birthday = automation('birthday', ['name' => 'Birthday Treat', 'voucher_id' => $voucher->id]);
    $profile = automation('profile_completed', ['active_since' => null]);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('related.referrals.saved', true)
        ->where('related.referrals.enabled', true)
        ->where('related.referrals.memberReward', ['kind' => 'voucher', 'voucher_id' => $voucher->id, 'points' => null])
        ->where('related.birthday', ['id' => $birthday->id, 'name' => 'Birthday Treat', 'voucherId' => $voucher->id, 'on' => true, 'href' => "/automations/{$birthday->id}"])
        ->where('related.profile', ['id' => $profile->id, 'name' => $profile->name, 'voucherId' => null, 'on' => false, 'href' => "/automations/{$profile->id}"])
        ->where('voucherNames', [(string) $voucher->id => 'Birthday cake']));
});

test('Related Reward Pages need the Mobile App; without it they are not sent', function () {
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page->where('mobileApp', false)->where('related', null));
});
