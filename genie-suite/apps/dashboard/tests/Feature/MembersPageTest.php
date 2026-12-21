<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April, at Outlet A and Outlet B.
 *
 * Bands: on 30 April, Outlet A has 4 active and 1 at risk (RM 100 a month),
 * and 1 member has never visited; on 31 May, Outlet A has 3 active, Outlet B
 * 2 active and 2 at risk (RM 300), and 3 have never visited. So 5 of 10
 * members are active at the end of May, 2 at risk.
 *
 * New members: May 2 at Outlet A and 1 with no order yet; April 1.
 *
 * Retention: on 31 May, 3 of Outlet A's 4 active a year before are still
 * active and Outlet B's 1 is not, 60%; on 30 April, 2 of 2.
 *
 * Funnel, May: 9 orders, 6 of them a member's: m1 3 at Outlet A (one in the
 * Mini Program, redeeming points), m2 1 at Outlet A (redeeming, not in the
 * app), m3 2 in the Mini Program at Outlet B. m1's Mini Program order is
 * EIOS's (channel mobile), m3's Genie's or Hungry House's (mobile_web): both
 * make an App User.
 */
function seedMembersFixture(int $tenantId): void
{
    $stage = fn (string $day, string $outlet, string $stage, int $members, float $spend = 0) => [
        'business_date' => $day, 'outlet_id' => $outlet, 'stage' => $stage, 'members' => $members, 'usual_monthly_spend' => $spend,
    ];

    seedDailyMemberStagesRows($tenantId, [
        $stage('2026-04-30', 'outlet-a', 'active', 4),
        $stage('2026-04-30', 'outlet-a', 'at_risk', 1, 100),
        $stage('2026-04-30', '', 'never_visited', 1),
        $stage('2026-05-31', 'outlet-a', 'active', 3),
        $stage('2026-05-31', 'outlet-b', 'active', 2),
        $stage('2026-05-31', 'outlet-b', 'at_risk', 2, 300),
        $stage('2026-05-31', '', 'never_visited', 3),
    ]);

    seedDailyNewMembersRows($tenantId, [
        ['business_date' => '2026-05-04', 'outlet_id' => 'outlet-a', 'new_members' => 2],
        ['business_date' => '2026-05-10', 'outlet_id' => '', 'new_members' => 1],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'new_members' => 1],
    ]);

    seedDailyMemberRetentionRows($tenantId, [
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'members_year_ago' => 4, 'still_active' => 3],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-b', 'members_year_ago' => 1, 'still_active' => 0],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'members_year_ago' => 2, 'still_active' => 2],
    ]);

    seedDailySalesByCustomerSegmentRows($tenantId, [
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-a', 'segment' => 'guest', 'total_orders' => 3, 'net_sales' => 30],
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-a', 'segment' => 'member', 'total_orders' => 4, 'net_sales' => 40],
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-b', 'segment' => 'member', 'total_orders' => 2, 'net_sales' => 20],
    ]);

    seedDailyMemberOrdersRows($tenantId, [
        ['business_date' => '2026-05-06', 'member_key' => 'm1', 'outlet_id' => 'outlet-a', 'orders' => 2],
        ['business_date' => '2026-05-06', 'member_key' => 'm1', 'outlet_id' => 'outlet-a', 'channel' => 'mobile', 'points_redeemed' => 50],
        ['business_date' => '2026-05-06', 'member_key' => 'm2', 'outlet_id' => 'outlet-a', 'points_redeemed' => 20],
        ['business_date' => '2026-05-06', 'member_key' => 'm3', 'outlet_id' => 'outlet-b', 'channel' => 'mobile_web', 'orders' => 2],
    ]);
}

/**
 * @param  array<string, mixed>  $query
 */
function membersPage(array $query = []): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    seedMembersFixture($tenant->id);

    return test()->actingAs($user)->get(route('members', [...may2026PeriodQueryParams(), ...$query]));
}

$near = fn (float $expected) => fn ($actual) => abs($actual - $expected) < 0.001;

test('the members page shows the bands, new members and retention as of the end of the period', function () use ($near) {
    membersPage()
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Members/MembersView')
            ->where('metrics.activeMembers.value', 5)
            ->where('metrics.activeMembers.previous', 4)
            ->where('metrics.activeMembers.series.30', 5)
            ->where('metrics.activeMembers.series.29', 4)
            ->where('notes.activeSharePct', $near(50))
            ->where('metrics.newMembers.value', 3)
            ->where('metrics.newMembers.previous', 1)
            ->where('metrics.memberRetentionRate.value', $near(60))
            ->where('metrics.memberRetentionRate.previous', $near(100))
            ->where('metrics.membersAtRisk.value', 2)
            ->where('metrics.membersAtRisk.previous', 1));
});

test('the acquisition funnel narrows from every order to the app users who redeemed', function () use ($near) {
    membersPage()
        ->assertInertia(fn (Assert $page) => $page
            ->has('funnel', 5)
            ->where('funnel.0', ['key' => 'guestOrders', 'value' => 9, 'ratePct' => null])
            ->where('funnel.1.key', 'memberOrders')
            ->where('funnel.1.value', 6)
            ->where('funnel.1.ratePct', $near(6 / 9 * 100))
            ->where('funnel.2', ['key' => 'uniqueMembers', 'value' => 3, 'ratePct' => null])
            ->where('funnel.3.value', 2)
            ->where('funnel.3.ratePct', $near(2 / 3 * 100))
            ->where('funnel.4.value', 1)
            ->where('funnel.4.ratePct', $near(50)));
});

test('the outlet filter counts members at the outlet that places them', function () use ($near) {
    membersPage(['outlets' => ['outlet-b']])
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.activeMembers.value', 2)
            ->where('notes.activeSharePct', $near(50))
            ->where('metrics.newMembers.value', 0)
            ->where('metrics.memberRetentionRate.value', $near(0))
            ->where('metrics.membersAtRisk.value', 2)
            ->where('funnel.0.value', 2)
            ->where('funnel.2.value', 1)
            ->where('funnel.4.value', 0));
});

test('a period with no orders has an empty funnel', function () {
    membersPage(['startDate' => '2026-03-01', 'endDate' => '2026-03-31', 'compareStartDate' => '2026-02-01', 'compareEndDate' => '2026-02-28'])
        ->assertInertia(fn (Assert $page) => $page
            ->where('funnel', [])
            ->where('metrics.activeMembers.value', null));
});
