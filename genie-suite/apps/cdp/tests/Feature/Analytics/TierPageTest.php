<?php

use App\Models\Tenant;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| A tier's page (HITL 3 group C, C1; CDP hi-fi `tier.html`), opened from its row on Loyalty Performance: its header
| (v1.1, HITL 76) with its place in the ladder and links to its Members and its rules; Tier Trend,
| the points of the Members on the tier on the as-of date over the dates against the period before, and its Profile,
| its share of the Members, their sales and the points outstanding, and its rules. The current Tenant's only. Its
| actions follow the staff's permissions. A tier the programme has not got, or a programme that is off, has no page.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
});

/**
 * The warehouse built for 2026-10-28: no tier on one Member (so the lowest's), Bronze on one and Gold on one, for
 * Hungry House, and a Gold Member of Kopi Corner's.
 *
 * @return array{none: array<string, mixed>, bronze: array<string, mixed>, gold: array<string, mixed>, theirs: array<string, mixed>}
 */
function tierWarehouse(): array
{
    WarehouseMarts::refresh('2026-10-28', '2026-10-28 18:30:00+00');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::firstOrder(4, '2026-01-01');

    return [
        'none' => WarehouseMarts::profile(['tenant_id' => 3, 'tier' => null, 'points_balance' => 10]),
        'bronze' => WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'BRONZE', 'points_balance' => 20]),
        'gold' => WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'GOLD', 'points_balance' => 700]),
        'theirs' => WarehouseMarts::profile(['tenant_id' => 4, 'tier' => 'GOLD', 'points_balance' => 9000]),
    ];
}

test('a tier\'s page: its rules, its Members\' points across the period against the one before, and its share of the programme', function () {
    signInToTenant($this->tenant, ['analyst']);
    $members = tierWarehouse();
    enableLoyalty(['points_per_ringgit' => '1.20', 'redemption_points' => 100, 'redemption_unit' => 150]);

    // The period is 1 to 28 Oct; the one before 3 to 30 Sep. Gold's 500 points from August open the period before.
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['gold']['member_id'], 'business_date' => '2026-08-01', 'points_earned' => 500]);
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['gold']['member_id'], 'business_date' => '2026-09-10', 'points_earned' => 100, 'points_redeemed' => 40]);
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['gold']['member_id'], 'business_date' => '2026-10-05', 'points_earned' => 200, 'points_redeemed' => 50, 'points_adjusted' => 20]);
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['gold']['member_id'], 'business_date' => '2026-10-20', 'points_expired' => 30]);
    // Another tier's Member, and another Tenant's Gold Member: not Gold's.
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['bronze']['member_id'], 'business_date' => '2026-10-10', 'points_earned' => 999]);
    WarehouseMarts::pointsDaily(['tenant_id' => 4, 'member_id' => $members['theirs']['member_id'], 'business_date' => '2026-10-10', 'points_earned' => 9000]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $members['gold']['member_id'], 'business_date' => '2026-10-20', 'collected' => 4000]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $members['bronze']['member_id'], 'business_date' => '2026-10-10', 'collected' => 1000]);
    WarehouseMarts::daily(['tenant_id' => 4, 'member_id' => $members['theirs']['member_id'], 'business_date' => '2026-10-10', 'collected' => 7000]);

    $this->get('/loyalty/tiers/GOLD?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Loyalty/Tier')
        // 1.2 points for each RM 1, times Gold's 1.5.
        // Third of the programme's four tiers, from the entry tier up.
        ->where('tier', ['code' => 'GOLD', 'name' => 'Gold', 'entry' => false, 'position' => 3, 'count' => 4, 'fromPoints' => 1500,
            'period' => 'rolling_12', 'earnRate' => 1.8])
        ->where('redemption', ['points' => 100, 'unit' => 150])
        ->where('asOf', '2026-10-28')
        ->where('points.now.issued', 200)
        ->where('points.now.used', 50)
        ->where('points.now.expired', 30)
        ->where('points.now.adjusted', 20)
        ->where('points.now.outstanding', 700)
        ->where('points.now.liability', 1050)
        ->where('points.was', ['issued' => 100, 'used' => 40, 'expired' => 0])
        ->where('points.before.outstanding', 560)
        ->has('points.series.outstanding', 28)
        ->where('points.series.outstanding.27', 700)
        ->has('points.previous.outstanding', 28)
        ->where('points.previous.outstanding.27', 560)
        ->where('profile', [
            'members' => 1, 'allMembers' => 3,
            'sales' => 4000, 'allSales' => 5000,
            'points' => 700, 'allPoints' => 730,
            'liability' => 1050,
        ]));
});

test('the lowest tier is the entry tier, and counts the Members with no tier recorded', function () {
    signInToTenant($this->tenant, ['analyst']);
    $members = tierWarehouse();
    enableLoyalty();
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['none']['member_id'], 'business_date' => '2026-10-10', 'points_earned' => 10]);
    WarehouseMarts::pointsDaily(['tenant_id' => 3, 'member_id' => $members['bronze']['member_id'], 'business_date' => '2026-10-11', 'points_earned' => 20]);

    $this->get('/loyalty/tiers/BRONZE?period=28')->assertOk()->assertInertia(fn ($page) => $page
        ->where('tier.entry', true)
        ->where('tier.position', 1)
        ->where('tier.count', 4)
        ->where('tier.earnRate', 1)
        ->where('points.now.issued', 30)
        ->where('profile.members', 2)
        ->where('profile.points', 30));
});

test('its actions follow the staff\'s permissions', function (string $role, bool $members, bool $builds, bool $configures) {
    signInToTenant($this->tenant, [$role]);
    tierWarehouse();
    enableLoyalty();

    $this->get('/loyalty/tiers/GOLD')->assertOk()->assertInertia(fn ($page) => $page
        ->where('membersHref', $members ? '/members?filter%5Btier%5D=GOLD' : null)
        ->where('segment', $builds ? ['href' => '/segments/create?tier=GOLD', 'existing' => false] : null)
        ->where('editHref', $configures ? '/loyalty/edit/tiers?tier=GOLD' : null)
        // The header's Qualifies and Earn Rate open Loyalty Rules, for staff who may see them.
        ->where('rulesHref', $configures ? '/loyalty' : null));
})->with([
    ['admin', true, true, true],
    ['marketer', false, true, true],
    ['support', true, false, false],
    ['analyst', false, false, false],
]);

test('a tier the programme has not got, or a programme that is off, has no page', function () {
    signInToTenant($this->tenant, ['admin']);
    tierWarehouse();

    $this->get('/loyalty/tiers/GOLD')->assertNotFound();

    enableLoyalty();
    $this->get('/loyalty/tiers/DIAMOND')->assertNotFound();
    $this->get('/loyalty/tiers/gold')->assertNotFound();
    $this->get('/loyalty/tiers/GOLD')->assertOk();
});

test('before the first build there are no figures, and when the warehouse cannot be read the page still opens with its rules', function () {
    signInToTenant($this->tenant, ['analyst']);
    enableLoyalty();

    $this->get('/loyalty/tiers/GOLD')->assertOk()->assertInertia(fn ($page) => $page->where('period', null)->where('tier.name', 'Gold')->missing('points')->missing('profile'));

    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->get('/loyalty/tiers/GOLD')->assertOk()->assertInertia(fn ($page) => $page->where('unavailable', true)->where('tier.name', 'Gold')->missing('points'));
});
