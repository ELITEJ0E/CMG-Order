<?php

use App\Customer\Members\Member;
use App\Customer\Vouchers\Voucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Tests\Support\WarehouseMarts;

/*
| The mobile app entitlement (R9): Genie sells the mobile app beside the CDP. Without it, the CDP refuses
| the app's backend, and staff see no Vouchers, Rewards or Campaign and Automation Voucher step.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

test('the CDP refuses the mobile app\'s backend for a Tenant without the mobile app, and still serves the mini program', function () {
    fakeGeniePos([organization(3, 'Hungry House', ['cdp'])]);
    $member = Member::factory()->create(['tenant_id' => 3]);

    appGet("members/{$member->id}")->assertForbidden()->assertJsonPath('code', 'mobile_app_not_entitled');
    appGet('rewards')->assertForbidden()->assertJsonPath('code', 'mobile_app_not_entitled');
    // The mini program gets past the entitlement to the route's own answer.
    consumerGet("members/{$member->id}/vouchers")->assertForbidden()->assertJsonPath('code', 'vouchers_app_only');
});

test('a Tenant with the mobile app but without the CDP is refused as before', function () {
    fakeGeniePos([organization(3, 'Hungry House', ['mobile_app'])]);

    appGet('rewards')->assertForbidden()->assertJsonPath('code', 'cdp_not_entitled');
});

test('without the mobile app, staff have no Voucher or Reward pages, and Campaigns have no Voucher step', function () {
    WarehouseMarts::fresh();
    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->create(['name' => 'RM5 off', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'valid_from' => '2026-01-01', 'valid_until' => '2099-12-31', 'created_by' => 1]));
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    foreach (['/vouchers', '/vouchers/create', "/vouchers/{$voucher->id}", '/rewards', '/rewards/create'] as $page) {
        $this->get($page)->assertForbidden();
    }

    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.vouchers', false)->where('nav.campaigns', true));
    $this->get('/campaigns/build?goal=win_back')->assertInertia(fn ($page) => $page->where('vouchers', null)->where('push.available', false));

    $this->post('/campaigns/launch', winBackPlan(['voucher_id' => $voucher->id]))
        ->assertSessionHasErrors(['voucher_id' => 'Vouchers need the mobile app, which your organisation does not have.']);
    $this->post('/campaigns/launch', winBackPlan(['channels' => ['push'], 'push_title' => 'We miss you', 'push_body' => 'Come back this week!']))
        ->assertSessionHasErrors(['channels' => 'Push needs the mobile app. Choose another channel.']);

    // An SMS alone needs only the CDP.
    $this->post('/campaigns/launch', winBackPlan())->assertSessionHasNoErrors();
});

test('with the mobile app, staff see the Voucher pages and the Voucher step', function () {
    WarehouseMarts::fresh();
    signInToTenant($this->tenant, ['admin']);

    $this->get('/vouchers')->assertOk();
    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.vouchers', true));
    $this->get('/campaigns/build?goal=win_back')->assertInertia(fn ($page) => $page->where('vouchers', [])->where('push.available', true));
});
