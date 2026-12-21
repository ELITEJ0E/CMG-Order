<?php

use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| Loyalty Performance's figure pages (CDP v1.1 gaps W10, LR-3 to LR-9; prototype v1.1 `points-issued.html` and its
| six siblings): each figure's trend against the period before, Redemption Rate and Redeeming Members point by point,
| and the breakdowns, by Order Channel, by Reward Type (Mobile App only) and by tier, for the current Tenant only.
| Points Used's Cash Uses drawer reads the points taken off bills, and the latest uses from the Points Ledger.
|
| The period is 1 to 28 Oct 2026 (28 days, the default); the one before 3 to 30 Sep.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
});

/**
 * The warehouse built for 2026-10-28, with both Tenants' first orders in January, and the programme on at RM1.50
 * for 100 points.
 */
function measuresWarehouse(): void
{
    WarehouseMarts::refresh('2026-10-28', '2026-10-28 18:30:00+00');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::firstOrder(4, '2026-01-01');
    enableLoyalty(['redemption_points' => 100, 'redemption_unit' => 150, 'minimum_units' => 2, 'points_to_cash' => true]);
}

/**
 * A Member on the tier (null for none recorded) and their points on each day given.
 *
 * @param  array<string, array<string, int>>  $days  by business date: points_earned, points_redeemed, points_expired, points_adjusted
 */
function holder(int $tenantId, ?string $tier, array $days): string
{
    $member = WarehouseMarts::profile(['tenant_id' => $tenantId, 'tier' => $tier])['member_id'];

    foreach ($days as $date => $points) {
        WarehouseMarts::pointsDaily(['tenant_id' => $tenantId, 'member_id' => $member, 'business_date' => $date, ...$points]);
    }

    return $member;
}

test('each of the seven figures has its page, on Loyalty Performance\'s points; any other is not found', function (string $slug, string $figure) {
    signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    $this->get("/loyalty/performance/{$slug}")->assertOk()->assertInertia(fn ($page) => $page->component('Loyalty/Measure')
        ->where('measure', $figure)
        ->where('enabled', true)
        ->where('terms', ['pointsToCash' => true, 'redemptionPoints' => 100, 'redemptionUnit' => 150, 'minimumPoints' => 200])
        ->where('period.interval', 'day')
        ->has('performance.series.issued', 28)
        ->has('performance.breakdown.tier', 4));
})->with([
    ['points-issued', 'issued'], ['points-used', 'used'], ['points-expired', 'expired'], ['points-outstanding', 'outstanding'],
    ['estimated-liability', 'liability'], ['redemption-rate', 'rate'], ['redeeming-members', 'redeeming'],
]);

test('an unknown figure is not found', function () {
    signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    $this->get('/loyalty/performance/points-gifted')->assertNotFound();
});

test('while the programme is off the page says so, with a way to its settings for loyalty.configure only', function (string $role, bool $configures) {
    signInToTenant($this->tenant, [$role]);
    WarehouseMarts::refresh('2026-10-28');

    $this->get('/loyalty/performance/points-issued')->assertOk()->assertInertia(fn ($page) => $page->component('Loyalty/Measure')
        ->where('enabled', false)
        ->where('settingsHref', $configures ? '/loyalty' : null)
        ->missing('performance'));
})->with([['admin', true], ['analyst', false]]);

test('Points Issued is broken down by the Order Channel the points were earned on, none for points not on an order, the most first', function () {
    signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-05', 'channel' => 'pos', 'points_earned' => 300]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-06', 'channel' => 'pos', 'points_earned' => 100, 'points_spent_cash' => 40, 'cash_uses' => 1]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-06', 'channel' => 'app', 'points_earned' => 150]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-07', 'points_earned' => 50]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-09-10', 'channel' => 'pos', 'points_earned' => 200]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-09-11', 'channel' => 'kiosk', 'points_earned' => 70]);
    // Spent only: no points issued on it in either period.
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-08', 'channel' => 'grabfood', 'points_spent_voucher' => 500]);
    // Before both periods, and another Tenant's.
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-08-01', 'channel' => 'pos', 'points_earned' => 999]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 4, 'business_date' => '2026-10-05', 'channel' => 'app', 'points_earned' => 9000]);

    $this->get('/loyalty/performance/points-issued?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.breakdown.channel', [
            ['key' => 'pos', 'now' => 400, 'was' => 200],
            ['key' => 'app', 'now' => 150, 'was' => 0],
            ['key' => '', 'now' => 50, 'was' => 0],
            ['key' => 'kiosk', 'now' => 0, 'was' => 70],
        ])
        ->missing('performance.breakdown.reward'));
});

test('Points Used splits points taken off a bill from points exchanged for a Reward, only where Members have the Mobile App', function () {
    $user = signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-05', 'channel' => 'pos', 'points_spent_cash' => 40, 'cash_uses' => 1]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-06', 'points_spent_voucher' => 200]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-09-10', 'channel' => 'app', 'points_spent_cash' => 10, 'cash_uses' => 1]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 4, 'business_date' => '2026-10-05', 'channel' => 'pos', 'points_spent_cash' => 9000, 'cash_uses' => 3]);

    $this->get('/loyalty/performance/points-used?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.breakdown.reward', [
            ['key' => 'cash', 'now' => 40, 'was' => 10],
            ['key' => 'voucher', 'now' => 200, 'was' => 0],
        ])
        ->missing('performance.breakdown.channel'));

    signInToTenant($this->tenant, ['analyst'], ['cdp']);

    $this->get('/loyalty/performance/points-used?period=28')->assertInertia(fn ($page) => $page
        ->missing('performance.breakdown.reward')
        ->has('performance.breakdown.tier', 4));
});

test('by tier, the points of the Members on each tier on the as-of date: flows against the period before, stocks against the day before it', function () {
    signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    // No tier recorded: counted at the lowest, Bronze.
    holder(3, null, [
        '2026-08-01' => ['points_earned' => 500],
        '2026-10-06' => ['points_earned' => 100, 'points_redeemed' => 30],
    ]);
    holder(3, 'GOLD', [
        '2026-09-10' => ['points_earned' => 100],
        '2026-09-12' => ['points_redeemed' => 20],
        '2026-10-05' => ['points_earned' => 200, 'points_redeemed' => 50, 'points_adjusted' => 10],
        '2026-10-20' => ['points_expired' => 40],
    ]);
    // A tier the programme no longer has, last under its code.
    holder(3, 'DIAMOND', ['2026-10-10' => ['points_earned' => 60]]);
    // After the as-of date, and another Tenant's.
    holder(3, 'GOLD', ['2026-10-29' => ['points_earned' => 777]]);
    holder(4, 'GOLD', ['2026-10-05' => ['points_earned' => 9000, 'points_redeemed' => 100]]);

    $flat = ['issued' => 0, 'used' => 0, 'expired' => 0, 'redeeming' => 0];

    $this->get('/loyalty/performance/points-outstanding?period=28')->assertInertia(fn ($page) => $page->where('performance.breakdown.tier', [
        // 500 + 100 - 30 = 570 points held, RM8.55; 500 the day before, RM7.50.
        [
            'key' => 'BRONZE', 'label' => 'Bronze',
            'now' => ['issued' => 100, 'used' => 30, 'expired' => 0, 'redeeming' => 1, 'outstanding' => 570, 'liability' => 855],
            'was' => $flat,
            'before' => ['outstanding' => 500, 'liability' => 750],
        ],
        ['key' => 'SILVER', 'label' => 'Silver', 'now' => [...$flat, 'outstanding' => 0, 'liability' => 0], 'was' => $flat, 'before' => ['outstanding' => 0, 'liability' => 0]],
        // 100 - 20 + 200 - 50 + 10 - 40 = 200 held; 80 the day before.
        [
            'key' => 'GOLD', 'label' => 'Gold',
            'now' => ['issued' => 200, 'used' => 50, 'expired' => 40, 'redeeming' => 1, 'outstanding' => 200, 'liability' => 300],
            'was' => ['issued' => 100, 'used' => 20, 'expired' => 0, 'redeeming' => 1],
            'before' => ['outstanding' => 80, 'liability' => 120],
        ],
        ['key' => 'PLATINUM', 'label' => 'Platinum', 'now' => [...$flat, 'outstanding' => 0, 'liability' => 0], 'was' => $flat, 'before' => ['outstanding' => 0, 'liability' => 0]],
        [
            'key' => 'DIAMOND', 'label' => 'DIAMOND',
            'now' => ['issued' => 60, 'used' => 0, 'expired' => 0, 'redeeming' => 0, 'outstanding' => 60, 'liability' => 90],
            'was' => $flat,
            'before' => ['outstanding' => 0, 'liability' => 0],
        ],
    ]));
});

test('Redemption Rate is the points used over the points issued, each point its own, none where nothing was issued', function () {
    signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-09-10', 'points_earned' => 100, 'points_spent' => 40, 'points_outstanding' => 60]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-05', 'points_earned' => 200, 'points_spent' => 50, 'points_outstanding' => 210]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-06', 'points_earned' => 300, 'points_spent' => 100, 'points_outstanding' => 410]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-07', 'points_spent' => 10, 'points_outstanding' => 400]);

    $this->get('/loyalty/performance/redemption-rate?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.series.rate', fn ($rate) => count($rate) === 28 && $rate[0] === null && $rate[4] === 0.25 && $rate[5] === 0.3333 && $rate[6] === null)
        // 160 of 500.
        ->where('performance.now.rate', 0.32)
        ->where('performance.was.rate', 0.4)
        ->where('performance.previous.rate.7', 0.4)
        ->missing('performance.now.redeeming'));
});

test('Redeeming Members counts each Member who spent points once in a point and once in the period, however often they spent', function () {
    signInToTenant($this->tenant, ['analyst']);
    measuresWarehouse();

    holder(3, 'GOLD', [
        '2026-10-05' => ['points_redeemed' => 10],
        '2026-10-06' => ['points_redeemed' => 5],
    ]);
    holder(3, null, [
        '2026-09-10' => ['points_redeemed' => 5],
        '2026-10-06' => ['points_redeemed' => 20],
        // Earned only: not redeeming.
        '2026-10-07' => ['points_earned' => 100],
    ]);
    holder(4, 'GOLD', ['2026-10-05' => ['points_redeemed' => 100]]);

    $this->get('/loyalty/performance/redeeming-members?period=28')->assertInertia(fn ($page) => $page
        ->where('performance.series.redeeming', fn ($members) => count($members) === 28 && $members[4] === 1 && $members[5] === 2 && $members[6] === 0 && $members->sum() === 3)
        ->where('performance.now.redeeming', 2)
        ->where('performance.previous.redeeming', fn ($members) => count($members) === 28 && $members[7] === 1 && $members->sum() === 1)
        ->where('performance.was.redeeming', 1)
        ->where('performance.breakdown.tier.0.now.redeeming', 1)
        ->where('performance.breakdown.tier.2.now.redeeming', 1)
        ->where('performance.breakdown.tier.2.was.redeeming', 0));
});

test('Cash Uses: the points taken off bills, their worth, the orders and the channels, with the latest uses from the Points Ledger', function (string $role, bool $personal) {
    signInToTenant($this->tenant, [$role]);
    measuresWarehouse();

    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-05', 'channel' => 'pos', 'points_spent_cash' => 300, 'cash_uses' => 2]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-06', 'channel' => 'app', 'points_spent_cash' => 500, 'cash_uses' => 1, 'points_spent_voucher' => 800]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-10-07', 'channel' => 'kiosk', 'points_earned' => 40]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 3, 'business_date' => '2026-09-10', 'channel' => 'pos', 'points_spent_cash' => 900, 'cash_uses' => 4]);
    WarehouseMarts::pointsChannelDay(['tenant_id' => 4, 'business_date' => '2026-10-05', 'channel' => 'pos', 'points_spent_cash' => 9000, 'cash_uses' => 9]);

    $alya = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Alya', 'last_name' => 'Rahman']);
    $ben = Member::factory()->create(['tenant_id' => 3, 'first_name' => 'Ben', 'last_name' => 'Tan']);
    $theirs = Member::factory()->create(['tenant_id' => 4]);
    $order = orderOn($alya, '2026-10-20', ['channel' => 'app']);
    $voucher = makeVoucher();
    issueVoucher($voucher, $ben);
    $copy = copyOf($voucher, $ben);
    $entry = fn (Member $member, PointKind $kind, int $points, string $at, array $more = []) => CurrentTenant::run($member->tenant_id, fn () => PointEntry::query()->create([
        'member_id' => $member->id, 'kind' => $kind, 'points' => $points, 'balance_after' => 0, 'recorded_at' => $at, ...$more,
    ]));
    // 21 Oct 23:30 in Kuala Lumpur is 21 Oct's business day; 28 Oct 16:30Z is 29 Oct's, after the dates.
    $entry($alya, PointKind::Redeem, -100, '2026-10-20T04:00:00Z', ['pos_order_id' => $order->pos_order_id]);
    $entry($ben, PointKind::Redeem, -50, '2026-10-21T15:30:00Z');
    $entry($ben, PointKind::Redeem, -800, '2026-10-22T04:00:00Z', ['member_voucher_id' => $copy->id]);
    $entry($ben, PointKind::Earn, 40, '2026-10-23T04:00:00Z');
    $entry($alya, PointKind::Redeem, -70, '2026-09-30T04:00:00Z');
    $entry($alya, PointKind::Redeem, -60, '2026-10-28T16:30:00Z');
    $entry($theirs, PointKind::Redeem, -999, '2026-10-20T04:00:00Z');

    $this->getJson('/loyalty/performance/points-used/cash-uses?period=28')->assertOk()->assertExactJson([
        'period' => ['start' => '2026-10-01', 'end' => '2026-10-28'],
        'redemption' => ['points' => 100, 'unit' => 150],
        // The till never takes points as cash.
        'notOffered' => ['pos'],
        // 800 points at RM1.50 for 100.
        'cash' => ['points' => 800, 'discount' => 1200, 'uses' => 3, 'channels' => [['key' => 'app', 'points' => 500], ['key' => 'pos', 'points' => 300]]],
        'latest' => [
            [
                'id' => PointEntry::withoutGlobalScopes()->where('member_id', $ben->id)->where('points', -50)->value('id'),
                'code' => $ben->fresh()->code, 'name' => $personal ? 'Ben Tan' : null, 'phone' => $personal ? $ben->phone : null,
                'href' => $personal ? "/members/{$ben->id}" : null, 'date' => '2026-10-21', 'channel' => null, 'points' => 50,
            ],
            [
                'id' => PointEntry::withoutGlobalScopes()->where('member_id', $alya->id)->where('points', -100)->value('id'),
                'code' => $alya->fresh()->code, 'name' => $personal ? 'Alya Rahman' : null, 'phone' => $personal ? $alya->phone : null,
                'href' => $personal ? "/members/{$alya->id}" : null, 'date' => '2026-10-20', 'channel' => 'app', 'points' => 100,
            ],
        ],
    ]);
})->with([['admin', true], ['support', true], ['analyst', false]]);

test('Cash Uses names the channels where points cannot be spent as cash: the till, any Loyalty Rules leave out, the Mobile App\'s only with it', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28', '2026-10-28 18:30:00+00');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    enableLoyalty(['points_to_cash' => true, 'spend_channels' => ['app']]);

    $this->getJson('/loyalty/performance/points-used/cash-uses')->assertOk()->assertJsonPath('notOffered', ['pos', 'mini_program']);

    signInToTenant($this->tenant, ['analyst'], ['cdp']);
    enableLoyalty(['points_to_cash' => true, 'spend_channels' => ['mini_program']]);

    $this->getJson('/loyalty/performance/points-used/cash-uses')->assertOk()->assertJsonPath('notOffered', ['pos']);
});

test('Cash Uses is not found while the programme is off', function () {
    signInToTenant($this->tenant, ['admin']);
    WarehouseMarts::refresh('2026-10-28');

    $this->getJson('/loyalty/performance/points-used/cash-uses')->assertNotFound();
});
