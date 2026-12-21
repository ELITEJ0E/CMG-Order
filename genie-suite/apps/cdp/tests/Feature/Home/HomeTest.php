<?php

use App\Models\Tenant;
use Illuminate\Support\Facades\Gate;
use Tests\Support\WarehouseMarts;

/*
| Home (CDP hi-fi v1.0 `home.html`; HITL 3 group A, A5): the greeting's shortcuts the person may open, and three
| figures, each its module's own: Active Members and Lapsing as Member Trends reads them (brand-wide), Member Share of
| Sales as Member Contribution reads it, at the outlets picked. The period is the 28 days to 28 Oct.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-29T02:00:00Z');
    WarehouseMarts::refresh('2026-10-28');
    WarehouseMarts::firstOrder(3, '2026-01-01');
    WarehouseMarts::lifecycleDaily(3, [
        '2026-09-30' => ['active' => 1, 'lapsing' => 2],
        '2026-10-28' => ['active' => 2, 'lapsing' => 1, 'never_visited' => 1],
    ]);
    WarehouseMarts::lifecycleDaily(4, ['2026-10-28' => ['active' => 90]]);
    WarehouseMarts::ordersDay(3, '2026-10-02', 10, 4, ['gross_sales' => 30000, 'member_gross_sales' => 16000]);
    WarehouseMarts::ordersDay(3, '2026-10-28', 5, 5, ['outlet_id' => 'OUT-2', 'gross_sales' => 25000, 'member_gross_sales' => 25000]);
    WarehouseMarts::ordersDay(3, '2026-09-15', 8, 2, ['gross_sales' => 20000, 'member_gross_sales' => 6000]);
});

test('Home is the root, and its figures are Member Trends\' stages and Member Contribution\'s figures for the same dates and outlets', function () {
    signInToTenant($this->tenant, ['analyst']);

    foreach (['period=28', 'period=28&outlets=OUT-2', 'period=91&outlets=,'] as $query) {
        $home = $this->get("/?{$query}")->assertOk()->assertInertia(fn ($page) => $page->component('Home')->where('today', '2026-10-29'))->inertiaProps();
        $lifecycle = $this->get("/lifecycle?{$query}")->inertiaProps();
        $contribution = $this->get("/orders/contribution?{$query}")->inertiaProps();

        expect($home['period'])->toBe($contribution['period'])
            ->and($home['outlets'])->toBe($contribution['outlets'])
            // Brand-wide: the stages do not follow the outlets.
            ->and($home['stages'])->toBe($lifecycle['stages'])
            ->and($home['contribution'])->toBe(collect($contribution['contribution'])->except('breakdown')->all())
            ->and($home)->not->toHaveKey('contribution.breakdown');
    }

    $this->get('/?period=28&outlets=OUT-2')->assertInertia(fn ($page) => $page
        ->where('stages', fn ($stages) => collect($stages)->pluck('members', 'key')->all() === ['active' => 2, 'lapsing' => 1, 'at_risk' => 0, 'dormant' => 0, 'never_visited' => 1])
        ->where('contribution.now', ['orders' => 5, 'memberOrders' => 5, 'sales' => 25000, 'memberSales' => 25000]));
});

test('the shortcuts are those the person may open: New Voucher with the Mobile App and Vouchers to manage, New Banner or Pop-up with Campaigns to manage, Import Members for admins', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->get('/')->assertInertia(fn ($page) => $page->where('shortcuts', ['campaign', 'voucher', 'segment', 'broadcast', 'banner', 'import']));

    signInToTenant($this->tenant, ['admin'], ['cdp']);
    $this->get('/')->assertInertia(fn ($page) => $page->where('shortcuts', ['campaign', 'segment', 'broadcast', 'banner', 'import']));

    signInToTenant($this->tenant, ['analyst']);
    $this->get('/')->assertInertia(fn ($page) => $page->where('shortcuts', []));
});

test('Home offers Import Members, as a shortcut and a Setup Guide step, only with what its pages need: Members\' personal data too', function () {
    signInToTenant($this->tenant, ['admin']);
    Gate::before(fn ($user, string $ability): ?bool => $ability === 'members.view_personal' ? false : null);

    $this->get('/')->assertInertia(fn ($page) => $page
        ->where('shortcuts', ['campaign', 'voucher', 'segment', 'broadcast', 'banner'])
        ->where('setup', fn ($steps) => ! collect($steps)->contains('key', 'import')));
    $this->get('/members/imports/create')->assertForbidden();
});

test('Home\'s Overall ROI card reads Campaign Performance\'s headline for the same period (v1.1 `home.html`)', function () {
    signInToTenant($this->tenant, ['analyst']);

    $home = $this->get('/?period=28')->assertOk()->inertiaProps();
    $campaigns = $this->get('/campaigns/performance?period=28')->inertiaProps();

    expect($home['campaigns'])->toBe(collect($campaigns['performance'])->only(['now', 'before', 'spark'])->all())
        ->and($home['campaigns'])->toHaveKeys(['now', 'before', 'spark']);
});

test('Home opens before the warehouse has a build, with the greeting and no figures', function () {
    WarehouseMarts::fresh();
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Home')
        ->where('period', null)
        ->missing('stages')
        ->has('shortcuts'));
});

test('Home needs cdp.view', function () {
    signInToTenant($this->tenant, ['not-a-cdp-role']);

    $this->get('/')->assertForbidden();
});
