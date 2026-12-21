<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\GiveTierReward;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\MemberTiers;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\TierChange;
use App\Customer\Loyalty\TierReward;
use App\Customer\Loyalty\TierRewards;
use App\Customer\Members\Member;
use App\Customer\Offers\OfferIssue;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Queue;

/*
| Tier rewards and perks (CDP HITL 40, group C6): each tier may give a Voucher on reaching it, one in the Member's
| birthday month and one each month, which the loyalty engine puts in the Wallet once in its time, and a perk Members
| read beside the tier. Rewards need the Mobile App and the programme on; one that can't be given is tried again each
| day while its time lasts. The tier editor saves them as programme settings, and Who Would Move counts how today's
| Members would sit on the tiers being drafted.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 26 Nov 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'birthday' => '1990-11-14']);
    $this->voucher = makeVoucher(['name' => 'Free drink']);
});

/**
 * The default tiers with these rewards and perks, by tier code.
 *
 * @param  array<string, array<string, mixed>>  $extras
 * @return list<array<string, mixed>>
 */
function tiersWith(array $extras): array
{
    return array_map(fn (array $tier): array => [...$tier, ...($extras[$tier['code']] ?? [])], ProgrammeVersion::DEFAULTS['tiers']);
}

/**
 * Put the Member on the tier, as the programme had, without a tier change.
 */
function placeOn(Member $member, string $code): void
{
    CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => MemberPoints::lockFor($member->id)->forceFill([
        'tier' => $code,
        'tier_reached_on' => '2026-01-01',
        'tier_review_on' => '2027-01-01',
    ])->save()));
}

function giveTierRewardsAt(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse($localTime, 'Asia/Kuala_Lumpur'));
    test()->artisan('loyalty:tier-rewards')->assertSuccessful();
}

/**
 * The Member's copies of the Voucher given as tier rewards: [kind, period, tier].
 *
 * @return list<array{string, string, string}>
 */
function tierRewardsOf(Member $member): array
{
    return CurrentTenant::run(3, fn (): array => TierReward::query()->where('member_id', $member->id)->orderBy('id')->get()
        ->map(fn (TierReward $reward): array => [$reward->kind->value, $reward->period, $reward->tier])->all());
}

function copiesOf(Voucher $voucher, Member $member): int
{
    return CurrentTenant::run(3, fn (): int => MemberVoucher::query()->where('voucher_id', $voucher->id)->where('member_id', $member->id)->count());
}

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function tiersForm(array $changes = []): array
{
    return [...ProgrammeVersion::DEFAULTS, 'enabled' => true, 'starts_on' => '2026-11-26', ...$changes];
}

/*
| Giving them
*/

test('reaching a tier gives its reward once, under a tier issue, and reaching it again gives it again', function () {
    enableLoyalty(['tiers' => tiersWith(['SILVER' => ['reward_up' => $this->voucher->id]])]);

    // RM500 is 500 qualifying points: Silver, from no tier.
    deliver(paid($this->member, 50000));
    deliver(paid($this->member, 1000, ['pos_order_id' => 'ORD-2']));

    $issue = CurrentTenant::run(3, fn () => OfferIssue::query()->sole());
    expect(copiesOf($this->voucher, $this->member))->toBe(1)
        ->and($issue->only(['source', 'source_name', 'issue_key']))->toBe(['source' => 'tier', 'source_name' => 'Silver tier: on reaching it', 'issue_key' => "tier:up:SILVER:{$this->voucher->id}"])
        ->and(tierRewardsOf($this->member)[0][0])->toBe('up');

    // Moved down by staff, then back up by the next order: a new reaching.
    $staff = User::factory()->create(['tenant_id' => 3]);
    CurrentTenant::run(3, function () use ($staff) {
        $programme = ProgrammeVersion::current();
        CustomerDatabase::transaction(fn () => app(MemberTiers::class)->set(MemberPoints::lockFor($this->member->id), $programme->tier('BRONZE'), $staff, 'Test'));
    });
    expect(copiesOf($this->voucher, $this->member))->toBe(1);

    deliver(paid($this->member, 1000, ['pos_order_id' => 'ORD-3']));
    expect(copiesOf($this->voucher, $this->member))->toBe(2)
        ->and(array_column(tierRewardsOf($this->member), 0))->toBe(['up', 'up']);

    // The job run again, or the daily run, gives nothing more.
    CurrentTenant::run(3, fn () => TierChange::query()->pluck('id')->each(fn (int $id) => (new GiveTierReward(3, $id))->handle(app(TierRewards::class))));
    giveTierRewardsAt('2026-11-27 00:40');
    expect(copiesOf($this->voucher, $this->member))->toBe(2);
});

test('the database gives a reward once in its time: a second row for the Member, kind and time is refused', function () {
    enableLoyalty(['tiers' => tiersWith(['SILVER' => ['reward_up' => $this->voucher->id]])]);
    deliver(paid($this->member, 50000));
    $given = CurrentTenant::run(3, fn (): TierReward => TierReward::query()->sole());

    // Two runs that both passed the check before either wrote: the key refuses the second (a savepoint keeps the
    // test's transaction usable).
    expect(fn () => CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => TierReward::query()->create([
        ...$given->only(['member_id', 'kind', 'period', 'tier', 'voucher_id', 'member_voucher_id']),
        'given_at' => now(),
    ]))))->toThrow(UniqueConstraintViolationException::class);
});

test('the reward on reaching a tier is queued on the Customer API\'s queue with the change', function () {
    Queue::fake();
    enableLoyalty(['tiers' => tiersWith(['SILVER' => ['reward_up' => $this->voucher->id]])]);
    placeOn($this->member, 'BRONZE');

    $staff = User::factory()->create(['tenant_id' => 3]);
    CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => app(MemberTiers::class)->set(MemberPoints::lockFor($this->member->id), ProgrammeVersion::current()->tier('SILVER'), $staff, 'Goodwill')));

    Queue::assertPushed(GiveTierReward::class, fn (GiveTierReward $job): bool => $job->tenantId === 3 && $job->connection === CustomerDatabase::CONNECTION);
});

test('moving down, or to a tier the programme moved them to, gives no reward on reaching', function () {
    enableLoyalty(['tiers' => tiersWith(['BRONZE' => [], 'SILVER' => ['reward_up' => $this->voucher->id]])]);
    placeOn($this->member, 'GOLD');
    $staff = User::factory()->create(['tenant_id' => 3]);

    CurrentTenant::run(3, fn () => CustomerDatabase::transaction(fn () => app(MemberTiers::class)->set(MemberPoints::lockFor($this->member->id), ProgrammeVersion::current()->tier('SILVER'), $staff, 'Down')));
    expect(copiesOf($this->voucher, $this->member))->toBe(0);

    // A tier the programme dropped: the review moves them to the tier their points give, which is not a reaching.
    placeOn($this->member, 'DIAMOND');
    deliver(paid($this->member, 50000));
    expect(CurrentTenant::run(3, fn () => TierChange::query()->latest('id')->first()->reason->value))->toBe('programme')
        ->and(copiesOf($this->voucher, $this->member))->toBe(0);
});

test('each month every Member on the tier is given its monthly Voucher once, and a Member who reached it mid-month at the next run', function () {
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_monthly' => $this->voucher->id]])]);
    placeOn($this->member, 'GOLD');
    $other = Member::factory()->create(['tenant_id' => 3]);
    placeOn($other, 'SILVER');

    giveTierRewardsAt('2026-11-26 00:40');
    giveTierRewardsAt('2026-11-27 00:40');
    expect(tierRewardsOf($this->member))->toBe([['monthly', '2026-11', 'GOLD']])
        ->and(copiesOf($this->voucher, $other))->toBe(0);

    // Gold since the 10th: given at the next run, then once in December like everyone.
    placeOn($other, 'GOLD');
    giveTierRewardsAt('2026-11-28 00:40');
    giveTierRewardsAt('2026-12-01 00:40');
    expect(tierRewardsOf($other))->toBe([['monthly', '2026-11', 'GOLD'], ['monthly', '2026-12', 'GOLD']])
        ->and(tierRewardsOf($this->member))->toBe([['monthly', '2026-11', 'GOLD'], ['monthly', '2026-12', 'GOLD']]);
});

test('a day the run missed is made up: the monthly Voucher on the 3rd, the birthday Voucher later in the month', function () {
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_monthly' => $this->voucher->id, 'reward_birthday' => $this->voucher->id]])]);
    placeOn($this->member, 'GOLD');

    giveTierRewardsAt('2026-11-03 09:00');

    expect(tierRewardsOf($this->member))->toBe([['monthly', '2026-11', 'GOLD'], ['birthday', '2026', 'GOLD']])
        ->and(copiesOf($this->voucher, $this->member))->toBe(2);
});

test('the birthday Voucher goes to Members on the tier in their birthday month, once a year, at the tier they are on then', function () {
    $cake = makeVoucher(['name' => 'Birthday cake']);
    enableLoyalty(['tiers' => tiersWith(['SILVER' => ['reward_birthday' => $this->voucher->id], 'GOLD' => ['reward_birthday' => $cake->id]])]);
    placeOn($this->member, 'SILVER');
    $december = Member::factory()->create(['tenant_id' => 3, 'birthday' => '1985-12-02']);
    placeOn($december, 'SILVER');
    $noBirthday = Member::factory()->create(['tenant_id' => 3, 'birthday' => null]);
    placeOn($noBirthday, 'SILVER');

    giveTierRewardsAt('2026-11-26 00:40');
    // Gold later in the month: the year's birthday Voucher is given already.
    placeOn($this->member, 'GOLD');
    giveTierRewardsAt('2026-11-27 00:40');

    expect(tierRewardsOf($this->member))->toBe([['birthday', '2026', 'SILVER']])
        ->and(copiesOf($cake, $this->member))->toBe(0)
        ->and(tierRewardsOf($december))->toBe([])
        ->and(tierRewardsOf($noBirthday))->toBe([]);

    giveTierRewardsAt('2026-12-01 00:40');
    expect(tierRewardsOf($december))->toBe([['birthday', '2026', 'SILVER']]);
});

test('a Voucher out of copies, paused, or at the Member\'s limit is not given, and is tried again while its time lasts', function () {
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['cap_per_member' => 1])->save());
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_monthly' => $this->voucher->id]])]);
    placeOn($this->member, 'GOLD');
    issueVoucher($this->voucher, $this->member);

    giveTierRewardsAt('2026-11-26 00:40');
    expect(tierRewardsOf($this->member))->toBe([]);

    // Paused, then the Member's limit raised: given once it is active again, in the same month.
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['cap_per_member' => 2, 'status' => VoucherStatus::Paused])->save());
    giveTierRewardsAt('2026-11-27 00:40');
    expect(tierRewardsOf($this->member))->toBe([]);

    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => VoucherStatus::Active])->save());
    giveTierRewardsAt('2026-11-28 00:40');
    expect(tierRewardsOf($this->member))->toBe([['monthly', '2026-11', 'GOLD']]);

    // Out of copies under its total cap: December's is not given.
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['cap_total' => 2, 'cap_per_member' => null])->save());
    giveTierRewardsAt('2026-12-01 00:40');
    expect(tierRewardsOf($this->member))->toHaveCount(1);
});

test('a reward on reaching a tier that could not be given is made up by the daily run for 7 days, and not after', function (string $runAt, array $given) {
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => VoucherStatus::Paused])->save());
    enableLoyalty(['tiers' => tiersWith(['SILVER' => ['reward_up' => $this->voucher->id]])]);
    deliver(paid($this->member, 50000));
    expect(copiesOf($this->voucher, $this->member))->toBe(0);

    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['status' => VoucherStatus::Active])->save());
    giveTierRewardsAt($runAt);

    expect(array_column(tierRewardsOf($this->member), 0))->toBe($given);
})->with([
    // Reached on 26 Nov at 12:00.
    'four days on' => ['2026-11-30 00:40', ['up']],
    'eight days on' => ['2026-12-04 12:00', []],
]);

test('an anonymised Member is given nothing', function () {
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_monthly' => $this->voucher->id]])]);
    placeOn($this->member, 'GOLD');
    anonymise($this->member);

    giveTierRewardsAt('2026-11-26 00:40');

    expect(copiesOf($this->voucher, $this->member))->toBe(0);
});

test('without the Mobile App, or with loyalty off, no tier reward is given', function () {
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_monthly' => $this->voucher->id]])]);
    placeOn($this->member, 'GOLD');
    fakeOrganizations([organization(3, 'Hungry House', ['dashboard', 'cdp'])]);

    giveTierRewardsAt('2026-11-26 00:40');
    expect(copiesOf($this->voucher, $this->member))->toBe(0);

    fakeOrganizations([organization(3, 'Hungry House')]);
    enableLoyalty(['enabled' => false, 'tiers' => tiersWith(['GOLD' => ['reward_monthly' => $this->voucher->id]])], since: '2026-11-26T00:00:00Z');
    cache()->flush();
    giveTierRewardsAt('2026-11-27 00:40');
    expect(copiesOf($this->voucher, $this->member))->toBe(0);
});

/*
| Saving them
*/

test('staff save a tier\'s rewards and perk; they wait for the start day and are in the Change Log', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', tiersForm([
        'tiers' => tiersWith(['GOLD' => ['reward_up' => $this->voucher->id, 'reward_monthly' => $this->voucher->id, 'perk' => '  Free upsize on drinks ']]),
        'starts_on' => '2026-12-01',
    ]))->assertRedirect('/loyalty')->assertSessionHasNoErrors();

    $waiting = CurrentTenant::run(3, fn () => ProgrammeVersion::waiting());
    $logged = CurrentTenant::run(3, fn (): array => ChangeLogEntry::query()->latest('id')->firstOrFail()->details);

    expect($waiting->tier('GOLD'))->rewardUp->toBe($this->voucher->id)
        ->and($waiting->tier('GOLD'))->rewardMonthly->toBe($this->voucher->id)
        ->and($waiting->tier('GOLD'))->rewardBirthday->toBeNull()
        ->and($waiting->tier('GOLD'))->perk->toBe('Free upsize on drinks')
        ->and(CurrentTenant::run(3, fn () => ProgrammeVersion::current()->tier('GOLD')->perk))->toBeNull()
        ->and(array_column($logged, 'field'))->toBe(['tiers'])
        ->and($logged[0]['after'][2])->toMatchArray(['code' => 'GOLD', 'reward_up' => $this->voucher->id, 'perk' => 'Free upsize on drinks']);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('waiting.programme.tiers.2.perk', 'Free upsize on drinks')
        ->where('voucherNames', [(string) $this->voucher->id => 'Free drink']));
});

test('a programme saved before tier rewards is the same programme saved since: an unchanged save makes no version', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);
    $before = CurrentTenant::run(3, fn () => ProgrammeVersion::query()->count());

    $this->put('/loyalty', tiersForm(['tiers' => tiersWith([])]))->assertRedirect('/loyalty');

    expect(CurrentTenant::run(3, fn () => ProgrammeVersion::query()->count()))->toBe($before);
});

test('a tier\'s rewards must be the Tenant\'s Vouchers that can be given, never on the first tier; one already saved may stay', function () {
    $paused = makeVoucher(['name' => 'Paused', 'status' => VoucherStatus::Paused]);
    $ended = makeVoucher(['name' => 'Ended', 'ended_at' => now()]);
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_birthday' => $paused->id]])]);
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', tiersForm(['tiers' => tiersWith([
        'BRONZE' => ['reward_up' => $this->voucher->id],
        'SILVER' => ['reward_monthly' => $paused->id],
        'GOLD' => ['reward_birthday' => $paused->id, 'reward_monthly' => $ended->id],
        'PLATINUM' => ['reward_up' => 999999],
    ])]))->assertSessionHasErrors([
        'tiers.0.reward_up' => 'Every Member starts at the first tier, so it has no reward on reaching it.',
        'tiers.1.reward_monthly' => 'That Voucher is paused.',
        'tiers.2.reward_monthly' => 'Choose one of your Vouchers that has not ended.',
        'tiers.3.reward_up' => 'Choose one of your Vouchers that has not ended.',
    ]);

    // The paused Voucher saved on Gold before stays without an error.
    expect(session('errors')->has('tiers.2.reward_birthday'))->toBeFalse();

    $this->put('/loyalty', tiersForm(['tiers' => tiersWith(['GOLD' => ['perk' => '<b>Bold</b>'], 'PLATINUM' => ['perk' => str_repeat('a', 121)]])]))
        ->assertSessionHasErrors(['tiers.2.perk' => 'Use letters and words only.', 'tiers.3.perk' => 'Keep the perk to 120 characters.']);
});

test('the edit page lists the Vouchers a tier may give, with why a chosen one can\'t be given now, and opens a tier from its link', function () {
    $paused = makeVoucher(['name' => 'Paused', 'status' => VoucherStatus::Paused]);
    makeVoucher(['name' => 'Another paused', 'status' => VoucherStatus::Paused]);
    enableLoyalty(['tiers' => tiersWith(['GOLD' => ['reward_birthday' => $paused->id]])]);
    signInToTenant($this->tenant, ['admin']);

    $this->get('/loyalty/edit/tiers?tier=GOLD')->assertInertia(fn ($page) => $page
        ->where('openTier', 'GOLD')
        ->where('maxPerk', 120)
        ->where('vouchers', [
            ['id' => $this->voucher->id, 'name' => 'Free drink', 'problem' => null],
            ['id' => $paused->id, 'name' => 'Paused', 'problem' => 'That Voucher is paused.'],
        ]));

    // Without the Mobile App, no Voucher is offered: the perk is.
    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/loyalty/edit/tiers')->assertInertia(fn ($page) => $page->where('vouchers', [])->where('openTier', null));
});

/*
| Who Would Move
*/

test('Who Would Move counts how today\'s Members would sit on the tiers being drafted', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);
    // 600 points on Silver; 1,600 on Silver (moves up to Gold on their next order); no tier yet with 100 points; no orders.
    deliver(paid($this->member, 60000));
    $gold = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($gold, 160000, ['pos_order_id' => 'ORD-2']));
    placeOn($gold, 'SILVER');
    $new = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($new, 10000, ['pos_order_id' => 'ORD-3']));
    CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $new->id)->update(['tier' => null]));
    Member::factory()->create(['tenant_id' => 3]);
    anonymise(Member::factory()->create(['tenant_id' => 3]));

    // Silver drafted from 700: the 600-point Member would move down, the 1,600 one past it to Gold.
    $draft = [
        ['code' => 'BRONZE', 'from_points' => 0],
        ['code' => 'SILVER', 'from_points' => 700],
        ['code' => 'GOLD', 'from_points' => 1500],
        ['code' => 'PLATINUM', 'from_points' => 3500],
    ];

    $this->postJson('/loyalty/edit/tiers/preview', ['tiers' => $draft, 'tier_period' => 'rolling_12'])->assertOk()->assertExactJson(['tiers' => [
        ['up' => 0, 'down' => 0, 'stay' => 2, 'past' => 0],
        ['up' => 0, 'down' => 1, 'stay' => 0, 'past' => 1],
        ['up' => 1, 'down' => 0, 'stay' => 0, 'past' => 0],
        ['up' => 0, 'down' => 0, 'stay' => 0, 'past' => 0],
    ]]);

    // A new tier on top from 1,000: the 1,600-point Member would move up into it.
    $this->postJson('/loyalty/edit/tiers/preview', ['tiers' => [...array_slice($draft, 0, 2), ['code' => null, 'from_points' => 1000]], 'tier_period' => 'rolling_12'])
        ->assertOk()->assertJsonPath('tiers.2', ['up' => 1, 'down' => 0, 'stay' => 0, 'past' => 0]);
});

test('Who Would Move counts from where Members are now, under the version in force, even while a change waits', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);
    // 100 points and no tier yet: Bronze now, by the thresholds in force.
    deliver(paid($this->member, 10000));
    CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $this->member->id)->update(['tier' => null]));

    // A change waits for 1 Dec with Silver from 50; the form starts from it. Members move only once it starts, so a
    // draft like it still moves this Member up into Silver, rather than finding them on it.
    $tiers = ProgrammeVersion::DEFAULTS['tiers'];
    $tiers[1]['from_points'] = 50;
    enableLoyalty(['tiers' => $tiers, 'starts_at' => '2026-11-30T16:00:00Z'], since: '2026-11-26T03:00:00Z');
    $draft = array_map(fn (array $tier): array => ['code' => $tier['code'], 'from_points' => $tier['from_points']], $tiers);

    $this->postJson('/loyalty/edit/tiers/preview', ['tiers' => $draft, 'tier_period' => 'rolling_12'])->assertOk()
        ->assertJsonPath('tiers.0', ['up' => 0, 'down' => 0, 'stay' => 0, 'past' => 1])
        ->assertJsonPath('tiers.1', ['up' => 1, 'down' => 0, 'stay' => 0, 'past' => 0]);
});

test('only staff who configure loyalty may count Who Would Move', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['support']);

    $this->postJson('/loyalty/edit/tiers/preview', ['tiers' => [['code' => 'BRONZE', 'from_points' => 0]], 'tier_period' => 'rolling_12'])->assertForbidden();
});

/*
| The perk in the APIs
*/

test('the perk reaches Genie POS and the apps beside the tier', function () {
    enableLoyalty(['tiers' => tiersWith(['SILVER' => ['perk' => 'Free upsize on drinks']])]);
    deliver(paid($this->member, 50000));

    posGet('loyalty/programme')->assertOk()
        ->assertJsonPath('tiers.0.perk', null)
        ->assertJsonPath('tiers.1.perk', 'Free upsize on drinks');

    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertOk()
        ->assertJsonPath('tier', ['code' => 'SILVER', 'name' => 'Silver', 'multiplier_bp' => 12500, 'perk' => 'Free upsize on drinks']);
});
