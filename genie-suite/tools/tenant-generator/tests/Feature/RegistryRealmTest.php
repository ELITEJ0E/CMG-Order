<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Registry\Registry;

/**
 * Each Demo Tenant's login lives in both realm files, so a fresh Keycloak gets it when it first imports its realm (a
 * running one gets it from bin/demo-tenant login, which reads the same files): the user demo-<name>@genie.test, and an
 * Organization for its Tenant, named by the realm's convention `Name (#id)`, with the user as a member. They differ
 * in the credential and the roles: dev's login has every dev login's password and both apps' admin role; staging's
 * has the placeholder its host fills from DEMO_TENANT_PASSWORD, and the CDP's admin role only, since staging's realm
 * has no dashboard client (its Dashboard signs in locally).
 */
dataset('realms', [
    'dev' => [
        'infra/keycloak/realm-genie.json',
        'password',
        ['dashboard' => ['admin'], 'cdp' => ['admin']],
        'password `password` (every dev login\'s), clientRoles dashboard/admin and cdp/admin',
    ],
    'staging' => [
        'infra/staging/keycloak/realm-genie.json',
        '${DEMO_TENANT_PASSWORD}',
        ['cdp' => ['admin']],
        'password "${DEMO_TENANT_PASSWORD}" (its host fills it), clientRoles cdp/admin only: staging has no dashboard client',
    ],
]);

it('has every Registry entry\'s login and Organization in the realm', function (string $file, string $password, array $roles, string $login): void {
    $root = dirname(base_path(), 2);
    $realm = json_decode((string) file_get_contents("{$root}/{$file}"), true, flags: JSON_THROW_ON_ERROR);
    $users = array_column($realm['users'] ?? [], null, 'username');
    $sorted = static function (array $roles): array {
        ksort($roles);

        return array_map(static function (array $names): array {
            sort($names);

            return $names;
        }, $roles);
    };

    foreach (Registry::find($root)->entries() as $entry) {
        $email = $entry->email();
        $brand = Archetype::named($entry->archetype)->brandName();
        $alias = "tenant-{$entry->tenantId}";
        $add = "Add to {$file} for Demo Tenant '{$entry->name}': the user {$email} ({$login}, emailVerified, enabled) and the "
            ."Organization {$alias}, \"{$brand} (#{$entry->tenantId})\", with attributes tenant_id [\"{$entry->tenantId}\"], "
            ."tenant_name [\"{$brand}\"] and entitlements dashboard, cdp and mobile_app (every app a Demo shows), and {$email} as a member";

        $problems = [];
        $user = $users[$email] ?? null;
        if ($user === null) {
            $problems[] = "no user {$email}";
        } else {
            if (($user['emailVerified'] ?? false) !== true || ($user['enabled'] ?? false) !== true) {
                $problems[] = 'the user is not emailVerified and enabled';
            }
            $credentials = array_values(array_filter(
                $user['credentials'] ?? [],
                fn (array $credential): bool => ($credential['type'] ?? null) === 'password',
            ));
            if (count($credentials) !== 1 || ($credentials[0]['value'] ?? null) !== $password
                || ($credentials[0]['temporary'] ?? null) !== false) {
                $problems[] = 'its password credential is not the one above, or is temporary';
            }
            if ($sorted($user['clientRoles'] ?? []) !== $sorted($roles)) {
                $problems[] = 'its clientRoles are '.json_encode($user['clientRoles'] ?? (object) []);
            }
        }

        $organization = array_values(array_filter(
            $realm['organizations'] ?? [],
            fn (array $organization): bool => ($organization['attributes']['tenant_id'] ?? []) === [(string) $entry->tenantId],
        ))[0] ?? null;
        if ($organization === null) {
            $problems[] = "no Organization with tenant_id [\"{$entry->tenantId}\"]";
        } else {
            if (($organization['alias'] ?? null) !== $alias || ($organization['name'] ?? null) !== "{$brand} (#{$entry->tenantId})") {
                $problems[] = 'the Organization\'s alias or name differs';
            }
            if (($organization['attributes']['tenant_name'] ?? null) !== [$brand]) {
                $problems[] = 'the Organization\'s tenant_name differs';
            }
            $entitlements = $organization['attributes']['entitlements'] ?? [];
            sort($entitlements);
            if ($entitlements !== ['cdp', 'dashboard', 'mobile_app']) {
                $problems[] = 'the Organization\'s entitlements are '.json_encode($organization['attributes']['entitlements'] ?? []);
            }
            if (! in_array($email, array_column($organization['members'] ?? [], 'username'), true)) {
                $problems[] = "{$email} is not a member of the Organization";
            }
        }

        if ($problems !== []) {
            $this->fail("{$add}. Found: ".implode('; ', $problems).'.');
        }
    }

    expect(Registry::find($root)->entries())->not->toBeEmpty();
})->with('realms');
