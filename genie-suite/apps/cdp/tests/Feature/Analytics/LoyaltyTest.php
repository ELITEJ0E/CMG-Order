<?php

use App\Analytics\BucketRules;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Loyalty Performance (slice 12, D2, D16; CDP hi-fi `rewards.html`): the programme's points issued, used, expired and
| outstanding, what they are worth at its redemption rate, and its Members, their sales and points by tier, for the
| current Tenant only. Everyone with cdp.view reads it; a tier's row opens its page (TierPageTest). While the programme is off there is nothing to show.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $this->travelTo('2026-10-29T02:00:00Z');
});

/**
 * The warehouse built for 2026-10-28, with both Tenants' first orders in January.
 */
function loyaltyWarehouse(): void
{
    WarehouseMarts::refresh('2026-10-28', '2026-10-28 18:30:00+00');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::firstOrder(4, '2026-01-01');
}

test('while the programme is off the page says so, with a way to its settings for loyalty.configure only', function (string $role, bool $configures) {
    signInToTenant($this->tenant, [$role]);
    loyaltyWarehouse();

    $this->get('/loyalty/analytics')->assertOk()->assertInertia(fn ($page) => $page->component('Loyalty/Analytics')
        ->where('enabled', false)
        ->where('settingsHref', $configures ? '/loyalty' : null)
        ->missing('points'));
})->with([['admin', true], ['analyst', false]]);

test('the points point by point across the period (a day each over 28 days, HITL 54), against the period before, the Tenant\'s own', function () {
    signInToTenant($this->tenant, ['analyst']);
    loyaltyWarehouse();
    enableLoyalty(['redemption_points' => 100, 'redemption_unit' => 150, 'minimum_units' => 2, 'points_to_cash' => true]);

    // The period is 1 to 28 Oct; the one before 3 to 30 Sep. A day with no row keeps the outstanding before it.
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-08-01', 'points_earned' => 500, 'points_outstanding' => 500]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-09-10', 'points_earned' => 100, 'points_spent' => 40, 'points_outstanding' => 560]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-09-30', 'points_expired' => 10, 'points_outstanding' => 550]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-05', 'points_earned' => 200, 'points_spent' => 50, 'points_adjusted' => 20, 'points_outstanding' => 720]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-20', 'points_expired' => 30, 'points_outstanding' => 690]);
    WarehouseMarts::pointsDay(['tenant_id' => 4, 'business_date' => '2026-10-10', 'points_earned' => 9000, 'points_outstanding' => 9000]);

    $this->get('/loyalty/analytics?period=28')->assertOk()->assertInertia(fn ($page) => $page->component('Loyalty/Analytics')
        ->where('enabled', true)
        ->where('settingsHref', null)
        ->where('asOf', '2026-10-28')
        ->where('terms', ['pointsToCash' => true, 'redemptionPoints' => 100, 'redemptionUnit' => 150, 'minimumPoints' => 200])
        ->where('period.interval', 'day')
        ->count('period.points', 28)
        ->where('period.points.0', ['start' => '2026-10-01', 'end' => '2026-10-01'])
        ->where('points.series.issued', fn ($issued) => count($issued) === 28 && $issued[4] === 200 && $issued->sum() === 200)
        ->where('points.series.outstanding', fn ($held) => $held[0] === 550 && $held[4] === 720 && $held[18] === 720 && $held[19] === 690 && $held[27] === 690)
        // 690 points at RM1.50 per 100.
        ->where('points.series.liability.27', 1035)
        // 550 + 200 - 50 - 30 + 20 = 690.
        ->where('points.now', ['issued' => 200, 'used' => 50, 'expired' => 30, 'adjusted' => 20, 'opening' => 550, 'outstanding' => 690, 'liability' => 1035])
        ->where('points.was', ['issued' => 100, 'used' => 40, 'expired' => 10])
        ->where('points.before', ['outstanding' => 550, 'liability' => 825]));
});

test('cut at the first order, there is no period before to compare with, and the outstanding starts from the latest before it', function () {
    signInToTenant($this->tenant, ['analyst']);
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-10-12');
    enableLoyalty();
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-01', 'points_adjusted' => 50, 'points_outstanding' => 50]);
    WarehouseMarts::pointsDay(['tenant_id' => 3, 'business_date' => '2026-10-14', 'points_expired' => 9, 'points_outstanding' => 41]);

    $this->get('/loyalty/analytics?period=28')->assertInertia(fn ($page) => $page
        ->count('period.points', 17)
        ->count('points.series.outstanding', 17)
        ->where('period.points.0.start', '2026-10-12')
        ->where('points.series.outstanding.0', 50)
        ->where('points.now', ['issued' => 0, 'used' => 0, 'expired' => 9, 'adjusted' => 0, 'opening' => 50, 'outstanding' => 41, 'liability' => 41])
        ->where('points.was', null)
        ->where('points.before', null));
});

test('Members are on the programme\'s tiers, lowest first, with their sales in the period, no tier counted at the lowest and a dropped tier last', function () {
    signInToTenant($this->tenant, ['analyst']);
    loyaltyWarehouse();
    enableLoyalty();

    $none = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => null, 'points_balance' => 10]);
    $bronze = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'BRONZE', 'points_balance' => 20]);
    $gold = WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'GOLD', 'points_balance' => 300]);
    WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'DIAMOND', 'points_balance' => 70]);
    // Joined after the as-of date: not yet counted.
    WarehouseMarts::profile(['tenant_id' => 3, 'tier' => 'GOLD', 'joined_on' => '2026-10-29', 'points_balance' => 0]);
    $theirs = WarehouseMarts::profile(['tenant_id' => 4, 'tier' => 'GOLD', 'points_balance' => 9000]);
    // The period is the 91 days from 30 Jul; the 1 Jul order is before it.
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $none['member_id'], 'business_date' => '2026-10-01', 'collected' => 1500]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $bronze['member_id'], 'business_date' => '2026-09-01', 'collected' => 500]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $gold['member_id'], 'business_date' => '2026-10-20', 'collected' => 4000]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $gold['member_id'], 'business_date' => '2026-10-21', 'collected' => 1000]);
    WarehouseMarts::daily(['tenant_id' => 3, 'member_id' => $gold['member_id'], 'business_date' => '2026-07-01', 'collected' => 9999]);
    WarehouseMarts::daily(['tenant_id' => 4, 'member_id' => $theirs['member_id'], 'business_date' => '2026-10-20', 'collected' => 7000]);

    $this->get('/loyalty/analytics?period=91')->assertInertia(fn ($page) => $page->where('tiers', [
        ['key' => 'BRONZE', 'label' => 'Bronze', 'multiplierBp' => 10000, 'members' => 2, 'sales' => 2000, 'points' => 30],
        ['key' => 'SILVER', 'label' => 'Silver', 'multiplierBp' => 12500, 'members' => 0, 'sales' => 0, 'points' => 0],
        ['key' => 'GOLD', 'label' => 'Gold', 'multiplierBp' => 15000, 'members' => 1, 'sales' => 5000, 'points' => 300],
        ['key' => 'PLATINUM', 'label' => 'Platinum', 'multiplierBp' => 20000, 'members' => 0, 'sales' => 0, 'points' => 0],
        ['key' => 'DIAMOND', 'label' => 'DIAMOND', 'multiplierBp' => null, 'members' => 1, 'sales' => 0, 'points' => 70],
    ]));
});

test('every CDP role reads Loyalty analytics; Save as Segment is on each tier\'s page now, not its row', function (string $role) {
    signInToTenant($this->tenant, [$role]);
    loyaltyWarehouse();
    enableLoyalty();

    $this->get('/loyalty/analytics')->assertOk()->assertInertia(fn ($page) => $page->has('tiers', 4)->missing('segments'));
})->with(['admin', 'marketer', 'support', 'analyst']);

test('a tier\'s Save as Segment opens the builder filled in with it, or the Segment that already has its rules', function () {
    signInToTenant($this->tenant, ['marketer']);
    enableLoyalty();

    $this->get('/segments/create?tier=GOLD')->assertOk()->assertInertia(fn ($page) => $page->component('Segments/Edit')
        ->where('suggestedName', 'Gold')
        ->where('rules', ['all' => [['fact' => 'tier', 'operator' => 'in', 'value' => ['GOLD']]]]));
    $this->get('/segments/create?tier=DIAMOND')->assertInertia(fn ($page) => $page->where('suggestedName', null)->where('rules', ['all' => []]));

    $this->post('/segments', ['name' => 'Our Golds', 'rules' => ['all' => [['fact' => 'tier', 'operator' => 'in', 'value' => ['GOLD']]]]])->assertRedirect();

    CurrentTenant::run(3, fn () => expect((new BucketRules)->link(tier: 'GOLD')['existing'])->toBeTrue());
});

test('before the first build there is no period, and when the warehouse cannot be read the page still opens', function () {
    signInToTenant($this->tenant, ['analyst']);
    enableLoyalty();

    $this->get('/loyalty/analytics')->assertOk()->assertInertia(fn ($page) => $page->where('enabled', true)->where('period', null)->missing('points'));

    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_no_such_warehouse']);
    DB::purge(WarehouseDatabase::CONNECTION);

    $this->get('/loyalty/analytics')->assertOk()->assertInertia(fn ($page) => $page->where('unavailable', true)->missing('points'));
});

test('on, before any Member earns or spends a point, the page says there is no points activity yet (v1.1 `rewards.html`, PV-44)', function () {
    signInToTenant($this->tenant, ['admin']);
    loyaltyWarehouse();
    enableLoyalty();

    $this->get('/loyalty/analytics')->assertOk()->assertInertia(fn ($page) => $page->where('enabled', true)->where('pointsActivity', false));

    $member = Member::factory()->for($this->tenant)->create();
    CurrentTenant::run(3, fn () => PointEntry::query()->create(['member_id' => $member->id, 'kind' => PointKind::Earn, 'points' => 40, 'balance_after' => 40, 'recorded_at' => now()]));

    $this->get('/loyalty/analytics')->assertOk()->assertInertia(fn ($page) => $page->where('pointsActivity', true));
});
