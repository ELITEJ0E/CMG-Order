<?php

use App\Analytics\BucketRules;
use App\Analytics\Period;
use App\Analytics\Rhythm;
use App\Analytics\Stage;
use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Member Trends (slice 12; CDP hi-fi `lifecycle.html`): each Lifecycle Stage over a period, the flows in it and the
| join cohorts, for the current Tenant only and from its first POS Order (D7, D12). Everyone with cdp.view reads it;
| the Recency Distribution's *Save as Segment* needs segments.build (D10, D11).
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->other = Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
});

function calendarDay(string $value): CarbonImmutable
{
    return CarbonImmutable::createFromFormat('!Y-m-d', $value);
}

/**
 * Members who joined on the day, as the stage history counts them: a profile and a first stage starting that day.
 */
function joinedMembers(int $tenantId, string $day, int $members, ?string $outlet = null): void
{
    foreach (range(1, $members) as $ignored) {
        $member = WarehouseMarts::profile(['tenant_id' => $tenantId, 'joined_on' => $day, 'joined_outlet_id' => $outlet])['member_id'];
        WarehouseMarts::stagePeriod(['tenant_id' => $tenantId, 'member_id' => $member, 'stage' => 'never_visited', 'started_on' => $day]);
    }
}

test('a period of bare digits is the last N days to the as-of date (28 by default), cut at the first order, with no day before or period before when that has no history', function () {
    $asOf = calendarDay('2026-10-28');

    $period = fn (?string $days, string $first): Period => Period::from($days, null, null, $asOf, calendarDay($first));

    expect($period('28', '2026-01-01')->toArray())->toMatchArray([
        'days' => 28, 'start' => '2026-10-01', 'end' => '2026-10-28', 'cut' => false, 'dayBefore' => '2026-09-30',
        'previous' => ['start' => '2026-09-03', 'end' => '2026-09-30'], 'interval' => 'day',
        'compare' => ['mode' => 'previous', 'align' => 'weekday', 'start' => '2026-09-03', 'end' => '2026-09-30'], 'query' => [],
    ])
        ->and($period('28', '2026-01-01')->toArray()['points'])->toHaveCount(28)
        ->and($period('abc', '2026-01-01')->days())->toBe(28)
        ->and($period(null, '2026-01-01')->days())->toBe(28)
        // Cut at the first order: nothing before it to compare with.
        ->and($period('364', '2026-09-12')->toArray())->toMatchArray(['days' => 364, 'start' => '2026-09-12', 'cut' => true, 'firstDay' => '2026-09-12', 'dayBefore' => null, 'previous' => null])
        // Starting on the first order, the day before has no history either.
        ->and($period('28', '2026-10-01')->toArray())->toMatchArray(['start' => '2026-10-01', 'cut' => false, 'dayBefore' => null, 'previous' => null]);
});

test('the stages show the Tenant\'s own Members on the last day, against the day before the period', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::firstOrder(4, '2026-01-01');
    WarehouseMarts::lifecycleDaily(3, [
        '2026-09-30' => ['active' => 1, 'lapsing' => 2],
        '2026-10-01' => ['active' => 1, 'lapsing' => 2],
        '2026-10-28' => ['active' => 2, 'lapsing' => 1, 'never_visited' => 1],
    ]);
    WarehouseMarts::lifecycleDaily(4, ['2026-10-28' => ['active' => 90]]);

    $this->get('/lifecycle?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Lifecycle/Index')
        ->where('unavailable', false)
        ->where('asOf', '2026-10-28')
        ->where('firstOrderOn', '2026-01-01')
        ->where('period.days', 28)
        // A point a day (HITL 54); the mart has every stage on every day, this one only the days it is given.
        ->where('stages.0', fn ($row) => $row->except('trend')->all() === ['key' => 'active', 'members' => 2, 'share' => 0.5, 'previous' => 1]
            && count($row['trend']) === 28 && $row['trend'][0] === 1 && $row['trend'][27] === 2)
        ->where('stages.1.key', 'lapsing')
        ->where('stages.1.previous', 2)
        ->where('stages.4', fn ($row) => $row['members'] === 1 && $row['share'] === 0.25 && $row['previous'] === 0 && $row['trend'][0] === 0 && $row['trend'][27] === 1)
        ->missing('moves')
        ->missing('segments'));

    // One day against a day picked (W16): the stages on 28 Oct against 1 Oct.
    $this->get('/lifecycle?period=2026-10-28&compare=2026-10-01')->assertOk()->assertInertia(fn ($page) => $page
        ->where('period.days', 1)
        ->where('period.dayBefore', '2026-10-01')
        ->where('period.compare', ['mode' => 'custom', 'align' => 'weekday', 'start' => '2026-10-01', 'end' => '2026-10-01'])
        ->where('period.query', ['period' => '2026-10-28', 'compare' => '2026-10-01'])
        ->where('stages.0.members', 2)
        ->where('stages.0.previous', 1)
        ->where('stages.1.previous', 2)
        ->where('stages.0.trend', [2]));
});

test('the trends count New Members a day, the Second-Order Rate and the Acquisition Funnel, against the period before', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::lifecycleDaily(3, ['2026-10-28' => ['active' => 4]]);
    // New Members: those whose first stage began in the dates, none of them yet judged by the Second-Order Rate.
    foreach (['2026-10-05' => 2, '2026-10-20' => 1, '2026-09-30' => 4, '2026-08-01' => 9] as $day => $members) {
        joinedMembers(3, $day, $members);
    }
    joinedMembers(4, '2026-10-05', 5);

    // Joined 30 days before the period (1 to 28 Sep), so each has had the 30 days: a second order within them (A),
    // none (B), the second past them (C), two orders on the day they joined (D).
    $joined = fn (string $on, array $visits, int $tenant = 3) => tap(WarehouseMarts::profile(['tenant_id' => $tenant, 'joined_on' => $on]), function (array $member) use ($visits, $tenant): void {
        foreach ($visits as $day => $count) {
            WarehouseMarts::daily(['tenant_id' => $tenant, 'member_id' => $member['member_id'], 'business_date' => $day, 'visits' => $count]);
        }
    });
    $joined('2026-09-02', ['2026-09-02' => 1, '2026-09-20' => 1]);
    $joined('2026-09-03', ['2026-09-03' => 1]);
    $c = $joined('2026-09-04', ['2026-09-04' => 1, '2026-10-05' => 1]);
    $d = $joined('2026-09-06', ['2026-09-06' => 2]);
    // Joined in the period: too soon to tell (F). 30 days before the period before (4 to 31 Aug): a second order (E).
    $f = $joined('2026-10-02', ['2026-10-02' => 1, '2026-10-03' => 1]);
    // App Users (HITL 14): F used the app in the period; C only before it and in the mini program; D, who did not
    // order in the period, used the app in it.
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $f['member_id'], 'business_date' => '2026-10-20']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $c['member_id'], 'business_date' => '2026-09-25']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $c['member_id'], 'business_date' => '2026-10-05', 'app' => 'mini_program']);
    WarehouseMarts::appDay(['tenant_id' => 3, 'member_id' => $d['member_id'], 'business_date' => '2026-10-05']);
    $joined('2026-08-10', ['2026-08-10' => 1, '2026-08-20' => 1]);
    $joined('2026-09-02', ['2026-09-02' => 1, '2026-09-03' => 1], tenant: 4);

    WarehouseMarts::ordersDay(3, '2026-10-02', 10, 4);
    WarehouseMarts::ordersDay(3, '2026-09-30', 99, 99);
    WarehouseMarts::ordersDay(4, '2026-10-02', 500, 500);

    $this->get('/lifecycle?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Lifecycle/Index')
        ->where('trends.newMembers.now', 3)
        ->where('trends.newMembers.was', 4)
        ->where('trends.newMembers.series', fn ($daily) => count($daily) === 28 && $daily[4] === 2 && $daily[19] === 1 && array_sum($daily->all()) === 3)
        ->where('trends.secondOrderRate.now', 0.5)
        ->where('trends.secondOrderRate.joined', 4)
        ->where('trends.secondOrderRate.was', 1)
        // The spark (v1.1): each day judges the Members who joined 30 days before it, A on 2 Oct to D on 6 Oct.
        ->where('trends.secondOrderRate.series', fn ($daily) => count($daily) === 28 && array_slice($daily->all(), 0, 7) === [null, 1, 0, 0, null, 1, null]
            && array_filter(array_slice($daily->all(), 7), fn ($rate) => $rate !== null) === [])
        // Members who ordered in the period: C and F; F used the app in it.
        ->where('trends.funnel', ['orders' => 10, 'memberOrders' => 4, 'members' => 2, 'appUsers' => 1]));

    // Against dates picked with a gap before the period (W16): August's nine, not the four of 30 September between.
    $this->get('/lifecycle?period=28&compare=2026-08-01..2026-08-28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('trends.newMembers.now', 3)
        ->where('trends.newMembers.was', 9));

    // Without the Mobile App the funnel ends at Unique Members.
    signInToTenant($this->tenant, ['analyst'], ['cdp']);
    $this->get('/lifecycle?period=28')->assertOk()->assertInertia(fn ($page) => $page->where('trends.funnel.appUsers', null));
});

test('with outlets picked, New Members and the Second-Order Rate count the Members who joined at them; the stages and the funnel stay the brand\'s', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::lifecycleDaily(3, ['2026-10-28' => ['active' => 4]]);
    // The outlets to pick from are those with orders.
    WarehouseMarts::ordersDay(3, '2026-10-02', 6, 3);
    WarehouseMarts::ordersDay(3, '2026-10-02', 4, 1, ['outlet_id' => 'OUT-2']);

    joinedMembers(3, '2026-10-05', 2, 'OUT-1');
    joinedMembers(3, '2026-10-20', 1, 'OUT-2');
    // Joined in the app, at no outlet: counted only under every outlet.
    joinedMembers(3, '2026-10-06', 1);
    joinedMembers(3, '2026-09-30', 1, 'OUT-1');

    // Judged by the Second-Order Rate in the dates: A at OUT-1 ordered again, B at OUT-2 did not.
    $a = WarehouseMarts::profile(['tenant_id' => 3, 'joined_on' => '2026-09-02', 'joined_outlet_id' => 'OUT-1'])['member_id'];
    $b = WarehouseMarts::profile(['tenant_id' => 3, 'joined_on' => '2026-09-03', 'joined_outlet_id' => 'OUT-2'])['member_id'];
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $a, 'business_date' => '2026-09-02', 'visits' => 2]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $b, 'business_date' => '2026-09-03']);

    $this->get('/lifecycle?period=28')->assertInertia(fn ($page) => $page
        ->where('outlets', ['options' => [['id' => 'OUT-1', 'name' => 'OUT-1'], ['id' => 'OUT-2', 'name' => 'OUT-2']], 'picked' => null])
        ->where('trends.newMembers.now', 4)
        ->where('trends.newMembers.was', 1)
        ->where('trends.secondOrderRate.now', 0.5));

    $this->get('/lifecycle?period=28&outlets=OUT-1')->assertInertia(fn ($page) => $page
        ->where('outlets.picked', ['OUT-1'])
        ->where('trends.newMembers.now', 2)
        ->where('trends.newMembers.was', 1)
        ->where('trends.newMembers.series', fn ($daily) => $daily[4] === 2 && array_sum($daily->all()) === 2)
        ->where('trends.secondOrderRate.now', 1)
        ->where('trends.secondOrderRate.joined', 1)
        ->where('trends.secondOrderRate.was', null)
        ->where('stages.0.members', 4)
        ->where('trends.funnel.orders', 10));

    // None picked is every outlet (Clear shows all, the user 2026-11-25).
    $all = $this->get('/lifecycle?period=28')->inertiaProps('trends');
    $this->get('/lifecycle?period=28&outlets=,')->assertInertia(fn ($page) => $page
        ->where('outlets.picked', null)
        ->where('trends.newMembers', $all['newMembers'])
        ->where('trends.secondOrderRate', $all['secondOrderRate']));
});

test('with the period before cut by the first order, the flows have nothing to compare with', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-09-20');
    WarehouseMarts::lifecycleDaily(3, ['2026-10-28' => ['active' => 1]]);

    $this->get('/lifecycle?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('trends.newMembers.was', null)
        ->where('trends.secondOrderRate.now', null)
        ->where('trends.secondOrderRate.joined', 0)
        ->where('trends.secondOrderRate.was', null)
        ->where('trends.secondOrderRate.series', fn ($daily) => array_filter($daily->all(), fn ($rate) => $rate !== null) === [])
        ->where('trends.funnel', ['orders' => 0, 'memberOrders' => 0, 'members' => 0, 'appUsers' => 0]));
});

test('the join cohorts are the latest 12 months from the first order, each with the share who visited in the months after', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-09-12');
    WarehouseMarts::lifecycleDaily(3, ['2026-10-28' => ['active' => 1]]);
    // Before the first order's month: Members imported before the CDP recorded an order.
    WarehouseMarts::joinCohort(['tenant_id' => 3, 'joined_month' => '2026-08-01', 'months_after' => 0, 'members' => 9, 'visited' => 0]);
    WarehouseMarts::joinCohort(['tenant_id' => 3, 'joined_month' => '2026-09-01', 'months_after' => 0, 'members' => 4, 'visited' => 3]);
    WarehouseMarts::joinCohort(['tenant_id' => 3, 'joined_month' => '2026-09-01', 'months_after' => 1, 'members' => 4, 'visited' => 1]);
    WarehouseMarts::joinCohort(['tenant_id' => 3, 'joined_month' => '2026-10-01', 'months_after' => 0, 'members' => 2, 'visited' => 2]);
    WarehouseMarts::joinCohort(['tenant_id' => 4, 'joined_month' => '2026-10-01', 'months_after' => 0, 'members' => 80, 'visited' => 1]);

    $this->get('/lifecycle?period=91')->assertInertia(fn ($page) => $page
        ->where('period', fn ($period) => $period['cut'] === true && $period['start'] === '2026-09-12' && $period['dayBefore'] === null)
        ->where('stages.0.previous', null)
        ->where('cohorts', [
            ['month' => '2026-09', 'members' => 4, 'months' => [['visited' => 3, 'share' => 0.75], ['visited' => 1, 'share' => 0.25], ...array_fill(0, 11, null)]],
            ['month' => '2026-10', 'members' => 2, 'months' => [['visited' => 2, 'share' => 1], ...array_fill(0, 12, null)]],
        ]));
});

test('before the first build or the Tenant\'s first order there is no period, and when the warehouse cannot be read the page still opens', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle')->assertOk()->assertInertia(fn ($page) => $page->component('Lifecycle/Index')
        ->where('unavailable', false)->where('asOf', null)->where('period', null)->missing('stages'));

    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(4, '2026-01-01');

    $this->get('/lifecycle')->assertInertia(fn ($page) => $page->where('asOf', '2026-10-28')->where('firstOrderOn', null)->where('period', null));

    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->get('/lifecycle')->assertOk()->assertInertia(fn ($page) => $page->where('unavailable', true)->where('period', null));
    $this->get('/lifecycle/recency')->assertOk()->assertInertia(fn ($page) => $page->where('unavailable', true)->missing('distribution'));
});

test('every CDP role reads the customer analytics, and only segments.build gets Save as Segment', function (string $role, bool $builds) {
    signInToTenant($this->tenant, [$role]);

    $this->get('/lifecycle')->assertOk()->assertInertia(fn ($page) => $page->where('nav.analytics', true));
    // A band's own Save as Segment is in its drawer, by the same permission (RecencyBandTest).
    $this->get('/lifecycle/recency?rhythm=weekly')->assertOk()->assertInertia(fn ($page) => $page
        ->missing('segments')
        ->where('rhythmSegment', fn ($segment) => ($segment !== null) === $builds));
})->with([['admin', true], ['marketer', true], ['support', false], ['analyst', false]]);

test('Save as Segment opens the Segment with the same rules, Prebuilt first, or the builder filled in', function () {
    signInToTenant($this->tenant, ['marketer']);
    $lapsing = lapsingSegment();
    $weekly = CurrentTenant::run(3, fn () => Segment::query()->where('prebuilt_key', 'weekly_regulars')->firstOrFail());

    CurrentTenant::run(3, function () use ($lapsing, $weekly) {
        $buckets = new BucketRules;

        expect($buckets->link(Stage::Lapsing, null))->toBe(['href' => "/segments/{$lapsing->id}", 'existing' => true])
            ->and($buckets->link(null, Rhythm::Weekly))->toBe(['href' => "/segments/{$weekly->id}", 'existing' => true])
            ->and($buckets->link(Stage::Active, null))->toBe(['href' => '/segments/create?stage=active', 'existing' => false])
            ->and($buckets->link(Stage::Lapsing, Rhythm::Weekly))->toBe(['href' => '/segments/create?stage=lapsing&rhythm=weekly', 'existing' => false])
            ->and(BucketRules::rules(Stage::AtRisk, Rhythm::NotKnownYet)->toArray())->toBe(['all' => [
                ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['at_risk']],
                ['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['not_known_yet']],
            ]])
            ->and(BucketRules::name(Stage::AtRisk, Rhythm::Weekly))->toBe('At risk · Weekly');
    });

    // An archived Segment is not opened.
    CurrentTenant::run(3, fn () => $lapsing->update(['archived_at' => now()]));

    CurrentTenant::run(3, fn () => expect((new BucketRules)->link(Stage::Lapsing, null)['existing'])->toBeFalse());
});

test('the builder opens filled in with a stage\'s and a Rhythm\'s rules and a suggested name', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/segments/create?stage=lapsing&rhythm=monthly')->assertOk()->assertInertia(fn ($page) => $page->component('Segments/Edit')
        ->where('suggestedName', 'Lapsing · Monthly')
        ->where('rules', ['all' => [
            ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing']],
            ['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['monthly']],
        ]]));

    $this->get('/segments/create?stage=nonsense')->assertInertia(fn ($page) => $page->where('suggestedName', null)->where('rules', ['all' => []]));
});
