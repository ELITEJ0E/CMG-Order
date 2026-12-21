<?php

use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Genie\Auth\Access\Product;
use Genie\Auth\Access\Role;
use Genie\Auth\Identity;
use Genie\Auth\Testing\FakeKeycloak;

it('names each role by product and Keycloak client role', function () {
    expect(Role::CdpMarketer->product())->toBe(Product::Cdp)
        ->and(Role::CdpMarketer->clientRole())->toBe('marketer')
        ->and(Role::DashboardViewer->product())->toBe(Product::Dashboard)
        ->and(Role::DashboardViewer->clientRole())->toBe('viewer');
});

it('gives every product at least one role and a unique client role per product', function (Product $product) {
    $clientRoles = array_map(fn (Role $role): string => $role->clientRole(), $product->roles());

    expect($clientRoles)->not->toBeEmpty()->and(array_unique($clientRoles))->toBe($clientRoles);
})->with(Product::cases());

it('sells the staff products, the mobile app and the POS as entitlements', function () {
    expect(Entitlement::values())->toBe(['dashboard', 'cdp', 'mobile_app', 'pos'])
        ->and(Product::Dashboard->entitlement())->toBe('dashboard')
        ->and(Product::Cdp->entitlement())->toBe('cdp')
        ->and(Entitlement::Dashboard->product())->toBe(Product::Dashboard)
        ->and(Entitlement::MobileApp->product())->toBeNull()
        ->and(Entitlement::Pos->product())->toBeNull()
        ->and(Entitlement::Pos->label())->toBe('Point of Sale');
});

it('keeps personal data and exports away from marketers and analysts', function () {
    foreach ([Role::CdpMarketer, Role::CdpAnalyst] as $role) {
        expect($role->grants(Permission::ViewMemberPersonalData))->toBeFalse()
            ->and($role->grants(Permission::ExportMembers))->toBeFalse();
    }

    expect(Role::CdpAdmin->grants(Permission::ExportMembers))->toBeTrue()
        ->and(Role::CdpSupport->grants(Permission::AdjustPoints))->toBeTrue()
        ->and(Role::CdpSupport->grants(Permission::SendBroadcasts))->toBeFalse();
});

it('lets only admins delete Members', function () {
    $deleters = array_values(array_filter(Role::cases(), fn (Role $role): bool => $role->grants(Permission::DeleteMembers)));

    expect($deleters)->toBe([Role::CdpAdmin]);
});

it('lets only admins import Members', function () {
    $importers = array_values(array_filter(Role::cases(), fn (Role $role): bool => $role->grants(Permission::ImportMembers)));

    expect($importers)->toBe([Role::CdpAdmin]);
});

it('lets admins and marketers set the loyalty programme, and nobody else', function () {
    $configurers = array_values(array_filter(Role::cases(), fn (Role $role): bool => $role->grants(Permission::ConfigureLoyalty)));

    expect($configurers)->toBe([Role::CdpAdmin, Role::CdpMarketer])
        ->and(Role::CdpMarketer->grants(Permission::AdjustPoints))->toBeFalse();
});

it('lets every Dashboard role export', function (Role $role) {
    expect($role->grants(Permission::ExportDashboard))->toBeTrue();
})->with(Product::Dashboard->roles());

it('gives every CDP role the CDP view permission', function (Role $role) {
    expect($role->grants(Permission::ViewCdp))->toBeTrue();
})->with(Product::Cdp->roles());

it('maps Keycloak client roles to catalogue roles of one product, ignoring the rest', function () {
    expect(Role::fromClientRoles(Product::Cdp, ['support', 'uma_authorization', 'genie_admin']))->toBe([Role::CdpSupport])
        ->and(Role::fromClientRoles(Product::Dashboard, []))->toBe([]);
});

it('checks permissions from the roles on this app\'s client', function () {
    $identity = Identity::fromClaims([...FakeKeycloak::claims(), ...FakeKeycloak::clientRoles('dashboard', ['viewer'])], 'dashboard');

    expect($identity->catalogueRoles())->toBe([Role::DashboardViewer])
        ->and($identity->can(Permission::ViewDashboard))->toBeTrue()
        ->and($identity->can(Permission::AdministerDashboard))->toBeFalse()
        ->and($identity->can(Permission::ViewCdp))->toBeFalse();
});

it('needs the app to say which product it is', function () {
    config(['genie-auth.product' => null]);

    Product::current();
})->throws(InvalidArgumentException::class, 'genie-auth.product');
