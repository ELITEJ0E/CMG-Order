<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April, at Outlet A and Outlet B; 100 points to RM 1.
 *
 * Sales: in May, members RM 60 in 3 orders at Outlet A and RM 20 in 2 at
 * Outlet B, non-members RM 40 in 4 at Outlet A. So members hold 80 of 120
 * (66.7%) and a member order (RM 16) is 60% above a non-member's (RM 10).
 * In April, RM 30 in 3 orders each: 50%, no uplift.
 *
 * Redeemed: in May, a Gold member 300 points (RM 3) at Outlet A and a Silver
 * member 100 (RM 1) at Outlet B, so RM 4 of RM 80, 5%; in April, 30 points
 * (RM 0.30) of RM 30, 1%.
 *
 * Balances: on 30 April, Gold 2 members with 5,000 points, Silver 1 with
 * 1,000; on 31 May, Gold 2 with 8,000, Silver 2 with 2,000, Bronze none, and
 * 1 member with no tier.
 */
function seedRewardsFixture(int $tenantId): void
{
    seedDailySalesByCustomerSegmentRows($tenantId, [
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-a', 'segment' => 'member', 'total_orders' => 3, 'net_sales' => 60],
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-b', 'segment' => 'member', 'total_orders' => 2, 'net_sales' => 20],
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-a', 'segment' => 'guest', 'total_orders' => 4, 'net_sales' => 40],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'segment' => 'member', 'total_orders' => 3, 'net_sales' => 30],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'segment' => 'guest', 'total_orders' => 3, 'net_sales' => 30],
    ]);

    seedDailyMemberOrdersRows($tenantId, [
        ['business_date' => '2026-05-06', 'member_key' => 'm1', 'outlet_id' => 'outlet-a', 'tier' => 'GOLD', 'orders' => 3, 'net_sales' => 60, 'points_redeemed' => 300],
        ['business_date' => '2026-05-06', 'member_key' => 'm2', 'outlet_id' => 'outlet-b', 'tier' => 'SILVER', 'orders' => 2, 'net_sales' => 20, 'points_redeemed' => 100],
        ['business_date' => '2026-04-10', 'member_key' => 'm1', 'outlet_id' => 'outlet-a', 'tier' => 'GOLD', 'orders' => 3, 'net_sales' => 30, 'points_redeemed' => 30],
    ]);

    seedDailyPointsOutstandingRows($tenantId, [
        ['business_date' => '2026-04-30', 'tier' => 'GOLD', 'members' => 2, 'points_outstanding' => 5000],
        ['business_date' => '2026-04-30', 'tier' => 'SILVER', 'members' => 1, 'points_outstanding' => 1000],
        ['business_date' => '2026-05-31', 'tier' => 'GOLD', 'members' => 2, 'points_outstanding' => 8000],
        ['business_date' => '2026-05-31', 'tier' => 'SILVER', 'members' => 2, 'points_outstanding' => 2000],
        ['business_date' => '2026-05-31', 'tier' => 'BRONZE', 'members' => 0, 'points_outstanding' => 0],
        ['business_date' => '2026-05-31', 'tier' => '', 'members' => 1, 'points_outstanding' => 0],
    ]);

    seedDimHhLoyaltyTiers($tenantId, [
        ['tier_name' => 'BRONZE', 'tier_rank' => 1],
        ['tier_name' => 'SILVER', 'tier_rank' => 2],
        ['tier_name' => 'GOLD', 'tier_rank' => 3],
    ]);
}

/**
 * @param  array<string, mixed>  $query
 */
function rewardsPage(array $query = []): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedRewardsFixture($tenant->id);

    return test()->actingAs($user)->get(route('rewards', [...may2026PeriodQueryParams(), ...$query]));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.001;

test('the rewards page shows what members are worth and what their rewards cost', function () use ($near) {
    rewardsPage()
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Rewards/RewardsView')
            ->where('metrics.memberSalesShare.value', $near(80 / 120 * 100))
            ->where('metrics.memberSalesShare.previous', $near(50))
            ->where('metrics.memberSalesShare.series.5', $near(80 / 120 * 100))
            ->where('metrics.memberAovUplift.value', $near(60))
            ->where('metrics.memberAovUplift.previous', $near(0))
            ->where('metrics.rewardCost.value', $near(5))
            ->where('metrics.rewardCost.previous', $near(1))
            ->where('metrics.pointsOutstanding.value', $near(100))
            ->where('metrics.pointsOutstanding.previous', $near(60))
            ->where('notes.pointsOutstanding', 10000));
});

test('member AOV uplift\'s trend line is the months to the period\'s', function () use ($near) {
    rewardsPage()
        ->assertInertia(fn (Assert $page) => $page
            ->has('metrics.memberAovUplift.series', 2)
            ->where('metrics.memberAovUplift.series.0', $near(0))
            ->where('metrics.memberAovUplift.series.1', $near(60)));
});

test('members by tier run up the ladder, leaving out tiers no one holds', function () use ($near) {
    rewardsPage()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tiers', 2)
            ->where('tiers.0', fn ($row) => $row['name'] === 'Silver' && $row['members'] === 2
                && abs($row['baseSharePct'] - 50) < 0.001 && abs($row['salesSharePct'] - 25) < 0.001
                && abs($row['rewardCost'] - 1) < 0.001 && abs($row['rewardCostPct'] - 5) < 0.001)
            ->where('tiers.1.name', 'Gold')
            ->where('tiers.1.salesSharePct', $near(75))
            ->where('tiers.1.rewardCost', $near(3)));
});

test('the outlet filter narrows sales and rewards but not the points members hold', function () use ($near) {
    rewardsPage(['outlets' => ['outlet-b']])
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.memberSalesShare.value', $near(100))
            ->where('metrics.memberAovUplift.value', null)
            ->where('metrics.rewardCost.value', $near(5))
            ->where('metrics.pointsOutstanding.value', $near(100))
            ->where('tiers.0.salesSharePct', $near(100))
            ->where('tiers.1', fn ($row) => $row['name'] === 'Gold' && $row['members'] === 2
                && $row['salesSharePct'] == 0 && $row['rewardCostPct'] === null));
});

test('a period before any balance has no points outstanding', function () {
    rewardsPage(['startDate' => '2026-03-01', 'endDate' => '2026-03-31', 'compareStartDate' => '2026-02-01', 'compareEndDate' => '2026-02-28'])
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.pointsOutstanding.value', null)
            ->where('notes.pointsOutstanding', null)
            ->where('metrics.rewardCost.value', null)
            ->where('tiers', []));
});

/**
 * @param  array<string, mixed>  $query
 */
function rewardMeasurePage(string $measure, array $query = []): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedRewardsFixture($tenant->id);

    return test()->actingAs($user)->get(route('rewards.measure', ['measure' => $measure, ...may2026PeriodQueryParams(), ...$query]));
}

test('member sales share breaks down by outlet and by the tier held on the day', function () use ($near) {
    rewardMeasurePage('member-sales-share')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Rewards/MeasureView')
            ->where('measure', 'memberSalesShare')
            ->where('metric.value', $near(80 / 120 * 100))
            ->where('compare', fn ($compare) => array_keys($compare->all()) === ['rewardCost'])
            ->where('months', [])
            ->where('breakdowns.outlets.0', fn ($row) => $row['key'] === 'outlet-a' && $row['memberNetSales'] == 60
                && abs($row['sharePct'] - 75) < 0.001 && abs($row['ratePct'] - 60) < 0.001 && abs($row['previousRatePct'] - 50) < 0.001)
            ->where('breakdowns.outlets.1', fn ($row) => $row['key'] === 'outlet-b' && $row['ratePct'] == 100 && $row['previousRatePct'] === null)
            ->where('breakdowns.tiers.0', fn ($row) => $row['name'] === 'Gold' && abs($row['ratePct'] - 50) < 0.001 && abs($row['previousRatePct'] - 50) < 0.001)
            ->where('breakdowns.tiers.1.ratePct', $near(20 / 120 * 100)));
});

test('member AOV uplift sets a tier\'s member order against every non-member order', function () use ($near) {
    rewardMeasurePage('member-vs-non-member-order-value')
        ->assertInertia(fn (Assert $page) => $page
            ->where('measure', 'memberAovUplift')
            ->where('months', fn ($months) => $months->pluck('month')->all() === ['2026-04', '2026-05']
                && abs($months[0]['value']) < 0.001 && abs($months[1]['value'] - 60) < 0.001)
            ->where('breakdowns.outlets.0', fn ($row) => $row['key'] === 'outlet-a' && $row['memberOrderValue'] == 20
                && $row['nonMemberOrderValue'] == 10 && abs($row['upliftPct'] - 100) < 0.001 && abs($row['previousUpliftPct']) < 0.001)
            ->where('breakdowns.outlets.1', fn ($row) => $row['nonMemberOrderValue'] === null && $row['upliftPct'] === null)
            ->where('breakdowns.tiers.0.upliftPct', $near(100))
            ->where('breakdowns.tiers.1', fn ($row) => $row['name'] === 'Silver' && abs($row['upliftPct']) < 0.001));
});

test('reward cost shows the points behind each row\'s cost, most points first', function () {
    rewardMeasurePage('reward-cost')
        ->assertInertia(fn (Assert $page) => $page
            ->where('compare', fn ($compare) => array_keys($compare->all()) === ['memberSalesShare'])
            ->where('breakdowns.outlets.0', fn ($row) => $row['key'] === 'outlet-a' && $row['pointsRedeemed'] === 300
                && $row['rewardValue'] == 3 && $row['memberNetSales'] == 60 && abs($row['costPct'] - 5) < 0.001 && abs($row['previousCostPct'] - 1) < 0.001)
            ->where('breakdowns.tiers.1', fn ($row) => $row['name'] === 'Silver' && $row['pointsRedeemed'] === 100 && $row['previousCostPct'] === null));
});

test('points outstanding breaks down by tier alone, up the ladder, with its value month by month', function () use ($near) {
    rewardMeasurePage('points-outstanding')
        ->assertInertia(fn (Assert $page) => $page
            ->where('metric.value', $near(100))
            ->where('compare', [])
            ->where('months', [['month' => '2026-04', 'value' => 60], ['month' => '2026-05', 'value' => 100]])
            ->has('breakdowns', 1)
            ->where('breakdowns.tiers.0', fn ($row) => $row['name'] === 'Silver' && $row['points'] === 2000
                && $row['value'] == 20 && abs($row['sharePct'] - 20) < 0.001 && $row['previousValue'] == 10)
            ->where('breakdowns.tiers.1', fn ($row) => $row['name'] === 'Gold' && $row['value'] == 80 && $row['previousValue'] == 50));
});

test('an unknown reward measure is not found', function () {
    rewardMeasurePage('points-redeemed')->assertNotFound();
});
