<?php

use Genie\Auth\Exceptions\InvalidIdentity;
use Genie\Auth\Identity;
use Genie\Auth\Testing\FakeKeycloak;

it('reads the Tenant, entitlements and roles from Keycloak claims', function () {
    $claims = [...FakeKeycloak::claims(), 'resource_access' => ['dashboard' => ['roles' => ['tenant_admin']], 'cdp' => ['roles' => ['other']]]];

    $identity = Identity::fromClaims($claims, 'dashboard');

    expect($identity->subject)->toBe('kc-user-1')
        ->and($identity->email)->toBe('owner@genie.test')
        ->and($identity->emailVerified)->toBeTrue()
        ->and($identity->tenantId)->toBe(3)
        ->and($identity->tenantName)->toBe('Hungry House')
        ->and($identity->entitlements)->toBe(['dashboard', 'cdp'])
        ->and($identity->roles)->toBe(['tenant_admin'])
        ->and($identity->isEntitledTo('cdp'))->toBeTrue()
        ->and($identity->isEntitledTo('pos'))->toBeFalse();
});

it('round-trips through the session array form', function () {
    $identity = Identity::fromClaims(FakeKeycloak::claims(), 'dashboard');

    expect(Identity::fromArray($identity->toArray()))->toEqual($identity);
});

it('refuses a user outside every Tenant organization', function () {
    Identity::fromClaims([...FakeKeycloak::claims(), 'genie_organization' => []], 'dashboard');
})->throws(InvalidIdentity::class, 'exactly one Tenant');

it('refuses a user in two Tenant organizations', function () {
    $claims = FakeKeycloak::claims();
    $claims['genie_organization']['tenant-2'] = $claims['genie_organization']['tenant-3'];

    Identity::fromClaims($claims, 'dashboard');
})->throws(InvalidIdentity::class, 'exactly one Tenant');

it('refuses an organization without a valid tenant_id', function (mixed $tenantId) {
    $claims = FakeKeycloak::claims();
    $claims['genie_organization']['tenant-3']['tenant_id'] = $tenantId;

    Identity::fromClaims($claims, 'dashboard');
})->with([[['0']], [['abc']], [[]], [null]])->throws(InvalidIdentity::class, 'tenant_id');

it('requires a subject and an email', function (string $claim) {
    $claims = FakeKeycloak::claims();
    unset($claims[$claim]);

    Identity::fromClaims($claims, 'dashboard');
})->with(['sub', 'email'])->throws(InvalidIdentity::class);
