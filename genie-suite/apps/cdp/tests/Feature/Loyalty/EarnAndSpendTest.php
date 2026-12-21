<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Rewards\Reward;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Where Members earn and spend points (CDP hi-fi `loyalty-settings.html` Ways to Earn and Ways to Spend, HITL 37):
| earning on spend can be turned off on its own and kept to some order channels; points spent as money off can be kept
| to the mini program or the Mobile App, and to a share of the order; claiming vouchers with points can be turned off.
| Programme settings like any other: they wait for their start day and are in the Change Log.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // 26 Nov 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-11-26T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789']);
});

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function earnSpendForm(array $changes = []): array
{
    return [...ProgrammeVersion::DEFAULTS, 'enabled' => true, 'starts_on' => '2026-11-26', ...$changes];
}

function earnedBy(Member $member): int
{
    return (int) CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $member->id)->value('balance'));
}

function tierOfMember(Member $member): ?string
{
    return CurrentTenant::run(3, fn () => MemberPoints::query()->where('member_id', $member->id)->value('tier'));
}

/**
 * Points-to-cash on an order of the mini program's (or, with `$app`, the Mobile App's) backend, with RM21.90 due.
 *
 * @param  array<string, mixed>  $body
 */
function cashOff(int $points, bool $app = false, array $body = []): TestResponse
{
    $body = ['member_id' => test()->member->id, 'order_id' => (string) Str::uuid(), 'outlet_id' => 'OUT-12', 'amount_due' => 2190, 'points' => $points, ...$body];

    return $app ? appPost('points/reservations', $body) : consumerPost('points/reservations', $body);
}

test('every version so far earned on every channel, let points pay all that was due, and sold Rewards', function () {
    expect(ProgrammeVersion::defaults()->only(['earn_on', 'earn_channels', 'spend_channels', 'spend_max_share', 'points_to_voucher']))->toBe([
        'earn_on' => true,
        'earn_channels' => ['pos', 'mini_program', 'app'],
        'spend_channels' => ['mini_program', 'app'],
        'spend_max_share' => 100,
        'points_to_voucher' => true,
    ]);
});

test('an order earns only in a channel the programme earns in', function () {
    enableLoyalty(['earn_channels' => ['pos']]);

    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-1']));
    expect(earnedBy($this->member))->toBe(100);

    // The mini program's order and the app's earn nothing; a channel the till names otherwise is the till's.
    deliverFromMiniProgram(miniProgramOrder(['member' => ['member_id' => $this->member->id], 'totals' => ['gross' => 5000, 'collected' => 5000, 'currency' => 'MYR']]));
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-2', 'channel' => 'app']));
    deliver(paid($this->member, 2000, ['pos_order_id' => 'ORD-3', 'channel' => 'kiosk']));

    expect(earnedBy($this->member))->toBe(120);
});

test('with earning on spend off, no order earns, but every order still counts toward tiers', function () {
    enableLoyalty(['earn_on' => false]);

    // RM600 is 600 qualifying points: Silver from 500.
    deliver(paid($this->member, 60000, ['pos_order_id' => 'ORD-1']));

    expect(earnedBy($this->member))->toBe(0)
        ->and(tierOfMember($this->member))->toBe('SILVER');
});

test('an order outside the channels chosen also counts toward tiers', function () {
    enableLoyalty(['earn_channels' => ['pos']]);

    deliverFromMiniProgram(miniProgramOrder(['member' => ['member_id' => $this->member->id], 'totals' => ['gross' => 60000, 'collected' => 60000, 'currency' => 'MYR']]));

    expect(earnedBy($this->member))->toBe(0)->and(tierOfMember($this->member))->toBe('SILVER');
});

test('the till reads where orders earn, and nowhere while earning on spend is off', function () {
    enableLoyalty(['earn_channels' => ['pos', 'mini_program']]);
    posGet('loyalty/programme')->assertOk()->assertJsonPath('earn', ['points_per_ringgit' => 1, 'channels' => ['pos', 'mini_program']]);

    enableLoyalty(['earn_on' => false]);
    posGet('loyalty/programme')->assertOk()->assertJsonPath('earn.channels', []);
});

test('points pay at most the share of the amount due the programme lets them, and the refusal says how much they can', function () {
    enableLoyalty(['points_to_cash' => true, 'spend_max_share' => 50]);
    deliver(paid($this->member, 100000, ['pos_order_id' => 'ORD-1']));

    // Half of RM21.90 is RM10.95: 10 whole units of RM1, 1,000 points.
    cashOff(1100)->assertStatus(422)->assertJson(['code' => 'discount_exceeds_share', 'max_share' => 50, 'max_discount' => 1095, 'max_points' => 1000]);
    cashOff(1000)->assertCreated()->assertJson(['points' => 1000, 'discount' => 1000]);
});

test('points are spent as cash only on the orders of the backends the programme lets them', function () {
    enableLoyalty(['points_to_cash' => true, 'spend_channels' => ['mini_program']]);
    deliver(paid($this->member, 100000, ['pos_order_id' => 'ORD-1']));

    cashOff(500, app: true)->assertStatus(409)->assertJsonPath('code', 'points_to_cash_not_here');
    cashOff(500)->assertCreated();

    enableLoyalty(['points_to_cash' => true, 'spend_channels' => ['app']]);

    cashOff(500)->assertStatus(409)->assertJsonPath('code', 'points_to_cash_not_here');
    cashOff(500, app: true)->assertCreated();
});

test('with claiming vouchers with points off, the shop is empty, nothing is exchanged, and Points-to-voucher says so', function () {
    enableLoyalty(['points_to_voucher' => false]);
    deliver(paid($this->member, 30000, ['pos_order_id' => 'ORD-1']));
    $voucher = makeVoucher(['name' => 'RM5 off']);
    $reward = CurrentTenant::run(3, fn (): Reward => Reward::query()->create(['voucher_id' => $voucher->id, 'name' => 'RM5 off', 'points' => 250, 'active' => true, 'created_by' => 1]));

    appGet('rewards', ['member_id' => $this->member->id])->assertOk()->assertJsonPath('data', []);
    appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->member->id])->assertStatus(409)->assertJsonPath('code', 'points_to_voucher_off');
    expect(earnedBy($this->member))->toBe(300);

    signInToTenant($this->tenant, ['marketer']);
    $this->get('/rewards')->assertInertia(fn ($page) => $page->component('Rewards/Index')->where('pointsToVoucher', false));

    enableLoyalty();
    appGet('rewards', ['member_id' => $this->member->id])->assertOk()->assertJsonCount(1, 'data');
    $this->get('/rewards')->assertInertia(fn ($page) => $page->where('pointsToVoucher', true));
});

test('staff choose where Members earn and spend; it is saved in the settings\' order and in the Change Log', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin']);

    $this->put('/loyalty', earnSpendForm([
        'earn_channels' => ['mini_program', 'pos'],
        'points_to_cash' => true,
        'spend_channels' => ['app'],
        'spend_max_share' => 40,
        'points_to_voucher' => false,
    ]))->assertRedirect('/loyalty')->assertSessionHasNoErrors();

    $version = CurrentTenant::run(3, fn (): ProgrammeVersion => ProgrammeVersion::current());
    $logged = CurrentTenant::run(3, fn (): array => ChangeLogEntry::query()->latest('id')->firstOrFail()->details);

    expect($version->only(['earn_on', 'earn_channels', 'spend_channels', 'spend_max_share', 'points_to_voucher']))->toBe([
        'earn_on' => true,
        'earn_channels' => ['pos', 'mini_program'],
        'spend_channels' => ['app'],
        'spend_max_share' => 40,
        'points_to_voucher' => false,
    ])->and($logged)->toEqual([
        ['field' => 'earn_channels', 'before' => ['pos', 'mini_program', 'app'], 'after' => ['pos', 'mini_program']],
        ['field' => 'points_to_cash', 'before' => false, 'after' => true],
        ['field' => 'spend_max_share', 'before' => 100, 'after' => 40],
        ['field' => 'spend_channels', 'before' => ['mini_program', 'app'], 'after' => ['app']],
        ['field' => 'points_to_voucher', 'before' => true, 'after' => false],
    ]);

    $this->get('/loyalty')->assertInertia(fn ($page) => $page
        ->where('programme.earn_channels', ['pos', 'mini_program'])
        ->where('programme.spend_max_share', 40)
        ->where('mobileApp', true));

    // The same choice in another order is no change.
    $this->put('/loyalty', earnSpendForm([
        'earn_channels' => ['pos', 'mini_program'],
        'points_to_cash' => true,
        'spend_channels' => ['app'],
        'spend_max_share' => 40,
        'points_to_voucher' => false,
    ]))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn (): int => ProgrammeVersion::query()->count()))->toBe(2);
});

test('a change to where Members earn waits for its start day', function () {
    enableLoyalty(since: '2026-11-01T02:00:00Z');
    signInToTenant($this->tenant, ['admin']);
    $this->put('/loyalty', earnSpendForm(['earn_on' => false, 'starts_on' => '2026-12-01']))->assertSessionHasNoErrors();

    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-1', 'business_date' => '2026-11-26', 'completed_at' => '2026-11-26T04:00:00Z']));
    expect(earnedBy($this->member))->toBe(100);

    $this->travelTo('2026-12-01T04:00:00Z');
    // Keycloak's keys again, as its cache ran out in the days between.
    $this->keycloak->discovery()->jwks();
    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-2', 'business_date' => '2026-12-01', 'completed_at' => '2026-12-01T04:00:00Z']));
    expect(earnedBy($this->member))->toBe(100);
});

test('where Members earn and spend is checked', function (array $changes, string $field, array $entitlements = ['cdp', 'mobile_app']) {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin'], $entitlements);

    $this->put('/loyalty', earnSpendForm($changes))->assertSessionHasErrors($field);
})->with([
    'nowhere to earn' => [['earn_channels' => []], 'earn_channels'],
    'nowhere to spend' => [['points_to_cash' => true, 'spend_channels' => []], 'spend_channels'],
    'spending at the POS' => [['points_to_cash' => true, 'spend_channels' => ['pos']], 'spend_channels.0'],
    'a channel not known' => [['earn_channels' => ['kiosk']], 'earn_channels.0'],
    'a share of 0' => [['spend_max_share' => 0], 'spend_max_share'],
    'a share over 100' => [['spend_max_share' => 101], 'spend_max_share'],
    // Without the Mobile App, its channel is no place at all.
    'only the Mobile App, without it' => [['earn_channels' => ['app']], 'earn_channels', ['cdp']],
    'only the Mobile App to spend, without it' => [['points_to_cash' => true, 'spend_channels' => ['app']], 'spend_channels', ['cdp']],
]);

test('nowhere to earn or spend is fine while that is off; without the Mobile App, its channel stays as saved', function () {
    enableLoyalty();
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $this->put('/loyalty', earnSpendForm(['earn_on' => false, 'earn_channels' => [], 'points_to_cash' => false, 'spend_channels' => []]))->assertSessionHasNoErrors();
    $this->put('/loyalty', earnSpendForm(['earn_channels' => ['pos', 'app']]))->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn (): array => ProgrammeVersion::current()->earn_channels))->toBe(['pos', 'app']);
    $this->get('/loyalty')->assertInertia(fn ($page) => $page->where('mobileApp', false));
    $this->get('/loyalty/edit/points')->assertInertia(fn ($page) => $page->where('mobileApp', false));
});
