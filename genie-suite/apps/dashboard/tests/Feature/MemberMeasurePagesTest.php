<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April. Outlet A's members joined through POS, Outlet B's
 * through BYOD.
 *
 * Bands: on 30 April, 4 active at Outlet A and 1 at Outlet B; on 31 May, 3
 * active at A, 2 active and 2 at risk (RM 300 a month) at B, 1 lapsed (RM 30)
 * and 1 lost (RM 50) at A, and 3 who never visited. The mart has no day after 31 May.
 *
 * New members: May 2 at A, 1 at B and 1 with no order yet; April 1 at A.
 *
 * Retention: on 31 May, 3 of A's 4 and none of B's 1; on 30 April, 2 of A's 2.
 */
function seedMemberMeasuresFixture(int $tenantId): void
{
    $joined = fn (string $outlet) => ['outlet-a' => 'POS', 'outlet-b' => 'BYOD', '' => ''][$outlet];
    $stage = fn (string $day, string $outlet, string $stage, int $members, float $spend = 0) => [
        'business_date' => $day, 'outlet_id' => $outlet, 'joined_through' => $joined($outlet),
        'stage' => $stage, 'members' => $members, 'usual_monthly_spend' => $spend,
    ];

    seedDailyMemberStagesRows($tenantId, [
        $stage('2026-04-30', 'outlet-a', 'active', 4),
        $stage('2026-04-30', 'outlet-b', 'active', 1),
        $stage('2026-05-31', 'outlet-a', 'active', 3),
        $stage('2026-05-31', 'outlet-b', 'active', 2),
        $stage('2026-05-31', 'outlet-b', 'at_risk', 2, 300),
        $stage('2026-05-31', 'outlet-a', 'lapsed', 1, 30),
        $stage('2026-05-31', 'outlet-a', 'lost', 1, 50),
        $stage('2026-05-31', '', 'never_visited', 3),
    ]);

    seedDailyNewMembersRows($tenantId, array_map(fn (array $row) => [...$row, 'joined_through' => $joined($row['outlet_id'])], [
        ['business_date' => '2026-05-04', 'outlet_id' => 'outlet-a', 'new_members' => 2],
        ['business_date' => '2026-05-05', 'outlet_id' => 'outlet-b', 'new_members' => 1],
        ['business_date' => '2026-05-10', 'outlet_id' => '', 'new_members' => 1],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'new_members' => 1],
    ]));

    seedDailyMemberRetentionRows($tenantId, array_map(fn (array $row) => [...$row, 'joined_through' => $joined($row['outlet_id'])], [
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'members_year_ago' => 4, 'still_active' => 3],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-b', 'members_year_ago' => 1, 'still_active' => 0],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'members_year_ago' => 2, 'still_active' => 2],
    ]));
}

/**
 * @param  array<string, string>  $period
 */
function memberMeasurePage(string $measure, array $period = []): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMemberMeasuresFixture($tenant->id);

    return test()->actingAs($user)->get(route('members.measure', ['measure' => $measure, ...may2026PeriodQueryParams(), ...$period]));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.001;

test('active members are broken down as of the end of the period, by outlet and joining channel', function () {
    memberMeasurePage('active-members')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Members/MeasureView')
            ->where('measure', 'activeMembers')
            ->where('metric.value', 5)
            ->where('breakdowns.outlets.0', fn ($row) => $row['key'] === 'outlet-a' && $row['value'] == 3 && $row['previous'] == 4)
            ->where('breakdowns.outlets.1.key', 'outlet-b')
            ->where('breakdowns.outlets.1.previous', 1)
            ->where('breakdowns.joined-through.0.name', 'POS')
            ->where('breakdowns.joined-through.1.name', 'BYOD')
            ->where('retention', [])
            ->where('recency', []));
});

test('a period past the last day the marts hold reads its levels as of that day', function () {
    memberMeasurePage('active-members', ['startDate' => '2026-06-01', 'endDate' => '2026-06-30', 'compareStartDate' => '2026-05-01', 'compareEndDate' => '2026-05-31'])
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', 5)
            ->where('breakdowns.outlets.0.value', 3)
            ->where('breakdowns.outlets.0.previous', 3));
});

test('new members sum the period\'s joiners at the outlet of their first order', function () {
    memberMeasurePage('new-members')
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', 4)
            ->has('breakdowns.outlets', 2)
            ->where('breakdowns.outlets.0', fn ($row) => $row['key'] === 'outlet-a' && $row['value'] == 2 && $row['previous'] == 1)
            ->where('breakdowns.outlets.1', fn ($row) => $row['key'] === 'outlet-b' && $row['value'] == 1 && $row['previous'] === null));
});

test('active members can be set beside new members, and new members beside every order, a day at a time', function () {
    memberMeasurePage('active-members')
        ->assertInertia(fn (Assert $page) => $page
            ->where('compare', fn ($compare) => array_keys($compare->all()) === ['newMembers'])
            ->where('compare.newMembers.value', 4));

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMemberMeasuresFixture($tenant->id);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-04-20', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'total_orders' => 3, 'net_sales' => 30],
        ['business_date' => '2026-05-20', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'total_orders' => 5, 'net_sales' => 50],
    ]);

    // A quarter: Sales would go by the week, but the members' trend is daily.
    test()->actingAs($user)
        ->get(route('members.measure', ['measure' => 'new-members', 'period' => 'custom', 'startDate' => '2026-04-01', 'endDate' => '2026-06-30']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.interval', 'day')
            ->where('compare', fn ($compare) => array_keys($compare->all()) === ['orders'])
            ->where('compare.orders.interval', 'day')
            ->where('compare.orders.value', 8));

    memberMeasurePage('member-retention-rate')
        ->assertInertia(fn (Assert $page) => $page->where('compare', []));
});

test('member retention rate shows the members behind each row\'s rate', function () use ($near) {
    memberMeasurePage('member-retention-rate')
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', $near(60))
            ->where('breakdowns', [])
            ->where('retention.outlets.0', fn ($row) => $row['key'] === 'outlet-a'
                && $row['membersYearAgo'] === 4 && $row['stillActive'] === 3
                && abs($row['ratePct'] - 75) < 0.001 && abs($row['previousRatePct'] - 100) < 0.001)
            ->where('retention.outlets.1', fn ($row) => $row['key'] === 'outlet-b' && $row['ratePct'] == 0 && $row['previousRatePct'] === null)
            ->where('retention.joined-through.0.name', 'POS'));
});

test('members at risk is the recency distribution of the four bands, lapsed and lost as dormant', function () use ($near) {
    memberMeasurePage('members-at-risk')
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric', null)
            ->where('breakdowns', [])
            ->has('recency', 4)
            ->where('recency.0.key', 'active')
            ->where('recency.0.members', 5)
            ->where('recency.0.sharePct', $near(500 / 9))
            ->where('recency.0.changePct', $near(0))
            ->where('recency.2', fn ($band) => $band['key'] === 'at_risk' && $band['members'] === 2
                && abs($band['sharePct'] - 200 / 9) < 0.001 && $band['usualMonthlySpend'] == 300 && $band['changePct'] === null)
            ->where('recency.2.trend', fn ($trend) => count($trend) === 31 && $trend->last() == 2 && $trend->first() == 0)
            ->where('recency.1.key', 'lapsing')
            ->where('recency.3.key', 'dormant')
            ->where('recency.3.members', 2)
            ->where('recency.3.usualMonthlySpend', $near(80)));
});

test('an unknown member measure is not found', function () {
    memberMeasurePage('lapsed-members')->assertNotFound();
});
