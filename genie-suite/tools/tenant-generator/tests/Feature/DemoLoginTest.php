<?php

declare(strict_types=1);

use Tests\Support\DemoStack;

/** bin/demo-tenant login, run as it is on a made-up checkout (Support/DemoStack.php), so no Keycloak is reached. */
const KOPITIAM = 'demo-kopitiam@genie.test';

const ADMIN_PASSWORD = DemoStack::ADMIN_PASSWORD;
const DEMO_PASSWORD = DemoStack::DEMO_PASSWORD;

beforeEach(function (): void {
    $this->stacks = [];
    $this->stack = fn (string $name): DemoStack => $this->stacks[] = new DemoStack($name);
});
afterEach(fn () => array_map(fn (DemoStack $stack) => $stack->remove(), $this->stacks));

dataset('stacks', ['dev' => ['dev'], 'compose' => ['compose']]);

it('adds the whole login as the stack\'s realm file has it, then changes nothing when run again', function (string $name): void {
    $stack = ($this->stack)($name);
    $file = $name === 'dev' ? 'infra/keycloak/realm-genie.json' : 'infra/staging/keycloak/realm-genie.json';
    $source = json_decode((string) file_get_contents("{$stack->root}/{$file}"), true);
    $user = array_column($source['users'], null, 'username')[KOPITIAM];
    $organization = array_column($source['organizations'], null, 'alias')['tenant-9001'];

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(0, $stack->output);

    $realm = $stack->realm();
    $id = $realm['users'][0]['id'];
    $password = $name === 'dev' ? 'password' : DEMO_PASSWORD;
    $roles = $user['clientRoles'];
    unset($user['clientRoles'], $organization['members']);
    $user['credentials'][0]['value'] = $password;
    expect($realm['users'])->toEqual([['id' => $id] + $user])
        ->and($realm['roles'])->toEqual([$id => $roles])
        ->and($realm['organizations'])->toEqual([['id' => $realm['organizations'][0]['id']] + $organization])
        ->and($realm['members'])->toBe([$realm['organizations'][0]['id'] => [$id]])
        ->and($stack->output)->toContain('ok: '.KOPITIAM.' is in an Organization of Tenant 9001.');

    $stack->writes();
    expect($stack->run(['login', 'kopitiam']))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('Nothing to add.')
        ->and($stack->writes())->toBe([])
        ->and($stack->realm())->toBe($realm);
})->with('stacks');

it('never shows a password, in an argument or in its output, even when Keycloak refuses', function (string $name): void {
    $stack = ($this->stack)($name);
    $stack->changeRealm(fn (array $realm): array => $realm + ['fail' => 'organizations']);

    $stack->run(['login', 'kopitiam', '--dry-run']);
    $shown = $stack->output;
    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1);
    $shown .= $stack->output;
    $stack->changeRealm(fn (array $realm): array => array_diff_key($realm, ['fail' => 1]));
    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(0, $stack->output);
    $shown .= $stack->output."\n".$stack->arguments();

    expect($shown)->not->toContain(ADMIN_PASSWORD)
        ->not->toContain(DEMO_PASSWORD)
        ->not->toContain('--password')
        ->not->toContain('"value"');
})->with('stacks');

it('adds only the part that is missing, and keeps the rest with its IDs', function (callable $remove, array $writes): void {
    $stack = ($this->stack)('dev');
    $stack->complete();
    $complete = $stack->realm();
    $stack->changeRealm($remove);
    $kept = $stack->realm();

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(0, $stack->output);

    $realm = $stack->realm();
    [$user, $organization] = [$realm['users'][0]['id'], $realm['organizations'][0]['id']];
    expect($stack->writes())->toBe(str_replace('{organization}', $organization, $writes))
        ->and($user === 'the-user')->toBe($kept['users'] !== [])
        ->and($organization === 'the-organization')->toBe($kept['organizations'] !== [])
        ->and($realm['members'])->toBe([$organization => [$user]])
        ->and(array_map(fn (array $roles): array => collect($roles)->sort()->values()->all(), $realm['roles'][$user]))
        ->toEqual(['dashboard' => ($kept['roles']['the-user']['dashboard'] ?? []) === ['viewer'] ? ['admin', 'viewer'] : ['admin'], 'cdp' => ['admin']])
        ->and(array_diff_key($realm['users'][0], ['id' => 1]))->toBe(array_diff_key($complete['users'][0], ['id' => 1]));
})->with([
    'the user' => [
        fn (array $realm): array => ['users' => [], 'roles' => [], 'members' => []] + $realm,
        ['create users', 'add-roles', 'add-roles', 'create organizations/{organization}/members'],
    ],
    'one role, beside one given by hand' => [
        fn (array $realm): array => ['roles' => ['the-user' => ['dashboard' => ['viewer'], 'cdp' => ['admin']]]] + $realm,
        ['add-roles'],
    ],
    'the Organization' => [
        fn (array $realm): array => ['organizations' => [], 'members' => []] + $realm,
        ['create organizations', 'create organizations/{organization}/members'],
    ],
    'the membership' => [
        fn (array $realm): array => ['members' => []] + $realm,
        ['create organizations/{organization}/members'],
    ],
]);

it('finishes a run that stopped half-way when it is run again', function (): void {
    $stack = ($this->stack)('compose');
    $stack->changeRealm(fn (array $realm): array => $realm + ['fail' => 'organizations']);

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->output)->toContain('500 Internal Server Error')
        ->toContain('run bin/demo-tenant login kopitiam --stack compose again');
    $user = $stack->realm()['users'][0];
    $stack->writes();

    $stack->changeRealm(fn (array $realm): array => array_diff_key($realm, ['fail' => 1]));
    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(0, $stack->output)
        ->and($stack->realm()['users'])->toBe([$user])
        ->and($stack->writes()[0])->toBe('create organizations');
});

it('refuses a password with a control character, which JSON has no plain form for', function (): void {
    $stack = ($this->stack)('compose');
    $stack->setDemoPassword("two\nlines");

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->output)->toContain('DEMO_TENANT_PASSWORD has a line break')->not->toContain('lines')
        ->and($stack->realm()['users'])->toBe([]);
});

it('asks no database', function (): void {
    $stack = ($this->stack)('compose');

    expect($stack->run(['login', 'kopitiam', '--dry-run']))->toBe(0, $stack->output)
        ->and($stack->arguments())->not->toContain('pg_isready');
});

it('refuses, before any write, what it could only fix by changing something', function (string $message, callable $change): void {
    $stack = ($this->stack)('dev');
    $stack->complete();
    $stack->changeRealm($change);
    $before = $stack->realm();

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->output)->toContain($message)->toContain('nothing was changed')
        ->and($stack->writes())->toBe([])
        ->and($stack->realm())->toBe($before);
})->with([
    'the name is another Tenant\'s' => ['has the name or alias of the Demo\'s', function (array $realm): array {
        $realm['organizations'][0]['attributes']['tenant_id'] = ['1001'];
        $realm['organizations'][0]['alias'] = 'tenant-1001';
        $realm['members'] = [];

        return $realm;
    }],
    'the alias is another Tenant\'s' => ['has the name or alias of the Demo\'s', function (array $realm): array {
        $realm['organizations'][0]['attributes']['tenant_id'] = ['1001'];
        $realm['organizations'][0]['name'] = 'Another Tenant';
        $realm['members'] = [];

        return $realm;
    }],
    'two Organizations of the Tenant' => ['2 Organizations have tenant_id 9001', function (array $realm): array {
        $realm['organizations'][] = ['id' => 'other', 'name' => 'Copy', 'alias' => 'copy'] + $realm['organizations'][0];

        return $realm;
    }],
    'the user is in another Tenant\'s' => ['the apps refuse a user in two', function (array $realm): array {
        $realm['organizations'][] = ['id' => 'other', 'name' => 'Other', 'alias' => 'other', 'enabled' => true, 'attributes' => ['tenant_id' => ['3']]];
        $realm['members'] = ['other' => [$realm['users'][0]['id']]];

        return $realm;
    }],
    'the user is disabled' => ['the user demo-kopitiam@genie.test is disabled', function (array $realm): array {
        $realm['users'][0]['enabled'] = false;

        return $realm;
    }],
    'the Organization is disabled' => ['the Organization Kopi Lane (#9001) is disabled', function (array $realm): array {
        $realm['organizations'][0]['enabled'] = false;

        return $realm;
    }],
    'the realm lacks the client' => ['the realm has no client dashboard', function (array $realm): array {
        unset($realm['clients']['dashboard'], $realm['roles'][$realm['users'][0]['id']]['dashboard']);

        return $realm;
    }],
    'the client lacks the role' => ['the client dashboard has no role admin', function (array $realm): array {
        $realm['clients']['dashboard'] = ['viewer'];
        unset($realm['roles'][$realm['users'][0]['id']]['dashboard']);

        return $realm;
    }],
]);

it('notes an Organization that differs from the realm file, and leaves it', function (): void {
    $stack = ($this->stack)('dev');
    $stack->complete();
    $stack->changeRealm(function (array $realm): array {
        $realm['organizations'][0]['attributes']['entitlements'] = ['cdp'];

        return $realm;
    });
    $before = $stack->realm();

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('the Organization\'s entitlements is [\'cdp\'], not')
        ->and($stack->realm())->toBe($before);
});

it('changes nothing in a dry run, or when the answer is no', function (string $name): void {
    $stack = ($this->stack)($name);

    expect($stack->run(['login', 'kopitiam', '--dry-run']))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('missing: the user '.KOPITIAM)->toContain('Dry run: nothing was changed.')
        ->and($stack->run(['login', 'kopitiam'], "n\n"))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('Nothing changed.')
        ->and($stack->writes())->toBe([])
        ->and($stack->run(['login', 'kopitiam'], "y\n"))->toBe(0, $stack->output)
        ->and($stack->writes())->toHaveCount($name === 'dev' ? 5 : 4);
})->with('stacks');

it('gives staging\'s Dashboard the same login, the password over standard input only', function (): void {
    $stack = ($this->stack)('compose');

    expect($stack->run(['login', 'hungry-house', '-y']))->toBe(0, $stack->output);
    $shown = $stack->output;
    // Again, with nothing to add in Keycloak: the Dashboard's part still runs, as on a host whose Keycloak has the login.
    $stack->writes();
    expect($stack->run(['login', 'hungry-house'], "y\n"))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('Nothing to add.')
        ->and($stack->writes())->toBe([]);
    $shown .= $stack->output."\n".$stack->arguments();

    $given = ['arguments' => ['9003', 'Hungry House', 'demo-hungry-house@genie.test'], 'password' => DEMO_PASSWORD];
    expect($stack->dashboardUsers())->toBe([$given, $given])
        ->and($shown)->not->toContain(DEMO_PASSWORD)->not->toContain(ADMIN_PASSWORD);
});

it('leaves the Dashboard alone on dev, in a dry run, when the answer is no, and when Keycloak\'s part is refused', function (): void {
    $dev = ($this->stack)('dev');
    expect($dev->run(['login', 'kopitiam', '-y']))->toBe(0, $dev->output)
        ->and($dev->dashboardUsers())->toBe([]);

    $stack = ($this->stack)('compose');
    $stack->complete();
    expect($stack->run(['login', 'kopitiam', '--dry-run']))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('php artisan demo-tenant:user -n 9001 Kopi Lane '.KOPITIAM)->toContain('Dry run: nothing was changed.')
        ->and($stack->run(['login', 'kopitiam'], "n\n"))->toBe(0, $stack->output)
        ->and($stack->output)->toContain('Nothing changed.');
    $stack->changeRealm(function (array $realm): array {
        $realm['users'][0]['enabled'] = false;

        return $realm;
    });
    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->dashboardUsers())->toBe([]);
});

it('stops before any write when staging\'s Dashboard isn\'t running', function (): void {
    $stack = ($this->stack)('compose');
    $stack->stop(['php']);

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->output)->toContain('The Dashboard (service php) isn\'t running')
        ->and($stack->writes())->toBe([])
        ->and($stack->dashboardUsers())->toBe([])
        ->and($stack->run(['login', 'kopitiam', '--dry-run']))->toBe(1);
});

it('fails when there is no password to give the Dashboard', function (): void {
    $stack = ($this->stack)('compose');
    $stack->complete();
    $stack->setDemoPassword('');

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->output)->toContain('has no DEMO_TENANT_PASSWORD in its environment')
        ->toContain('run bin/demo-tenant login kopitiam --stack compose again');
});

it('refuses on staging when Keycloak\'s container has no DEMO_TENANT_PASSWORD, adding nothing', function (): void {
    $stack = ($this->stack)('compose');
    file_put_contents("{$stack->root}/fake/container.json", json_encode(['KC_BOOTSTRAP_ADMIN_USERNAME' => 'admin', 'KC_BOOTSTRAP_ADMIN_PASSWORD' => ADMIN_PASSWORD]));

    expect($stack->run(['login', 'kopitiam', '-y']))->toBe(1)
        ->and($stack->output)->toContain('has no DEMO_TENANT_PASSWORD in its environment')
        ->and($stack->realm()['users'])->toBe([]);
});

it('is the command that up names when the login is missing', function (string $name, string $command): void {
    $stack = ($this->stack)($name);

    $stack->run(['up', 'kopitiam', '--dry-run']);
    expect($stack->output)->toContain("Keycloak has no login demo-kopitiam@genie.test in an Organization of Tenant 9001: add it with {$command}.");

    $stack->complete();
    $stack->run(['up', 'kopitiam', '--dry-run']);
    expect($stack->output)->toContain('ok: '.KOPITIAM.' is in an Organization of Tenant 9001.');
})->with([
    ['dev', 'bin/demo-tenant login kopitiam'],
    ['compose', 'bin/demo-tenant login kopitiam --stack compose'],
]);

it('seeds only the Demo named, and checks it with 512 MB', function (): void {
    $stack = ($this->stack)('compose');

    $stack->run(['up', 'kopitiam', '--dry-run']);
    expect($stack->output)->toContain('php artisan demo-tenant:seed kopitiam')
        ->and($stack->run(['check', 'kopitiam']))->toBe(0, $stack->output)
        ->and($stack->arguments())->toContain('demo php -d memory_limit=512M artisan demo-tenant:check kopitiam');
});
