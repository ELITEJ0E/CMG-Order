<?php

use App\Models\Tenant;

/*
| Settings ▸ Products (CDP hi-fi v1.0 `settings-products.html`, HITL 3 group D, D1): the Beely products the Tenant
| has. The POS and the mini program come with the CDP; the Mobile App is an entitlement on the Tenant's Keycloak
| Organization (ADR-047), read here.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

test('every staff member sees the products, with the Mobile App as the Tenant\'s entitlements set it', function (string $role) {
    signInToTenant($this->tenant, [$role]);

    $this->get('/settings/products')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Settings/Products')
        ->where('products', [
            ['key' => 'pos', 'included' => true, 'on' => true],
            ['key' => 'mini_program', 'included' => true, 'on' => true],
            ['key' => 'mobile_app', 'included' => false, 'on' => true],
        ])
        ->where('nav.products', true));
})->with(['admin', 'marketer', 'support', 'analyst']);

test('a Tenant without the Mobile App sees it off', function () {
    signInToTenant($this->tenant, ['admin'], ['cdp']);

    $this->get('/settings/products')->assertInertia(fn ($page) => $page->where('products.2', ['key' => 'mobile_app', 'included' => false, 'on' => false]));
});
