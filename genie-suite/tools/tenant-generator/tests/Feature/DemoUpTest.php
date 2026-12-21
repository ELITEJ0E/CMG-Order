<?php

declare(strict_types=1);

use Tests\Support\DemoStack;

/** bin/demo-tenant up, run as it is on a made-up checkout (Support/DemoStack.php), so nothing is loaded anywhere. */
beforeEach(function (): void {
    $this->stacks = [];
    $this->stack = fn (string $name): DemoStack => $this->stacks[] = new DemoStack($name);
});
afterEach(fn () => array_map(fn (DemoStack $stack) => $stack->remove(), $this->stacks));

it('runs every Demo with --all, the next one too when one fails, and fails naming each', function (): void {
    $stack = ($this->stack)('compose');
    // The first one's login is missing, so its guards stop it.
    $stack->complete('hungry-house');

    expect($stack->run(['up', '--all', '-y', '--before-nightly']))->toBe(1, $stack->output)
        ->and($stack->output)->toContain('Keycloak has no login demo-kopitiam@genie.test')
        ->toMatch('/  failed: kopitiam .*\n  ok: hungry-house\n/')
        ->and($stack->arguments())->toContain('artisan demo-tenant:seed hungry-house')
        ->toContain('artisan demo-tenant:check hungry-house')
        ->not->toContain('artisan demo-tenant:seed kopitiam')
        ->not->toContain('request dashboard');
});

it('passes with --all when every Demo does, in the Registry\'s order, asking nothing', function (): void {
    $stack = ($this->stack)('compose');
    $stack->complete('kopitiam', 'hungry-house');

    expect($stack->run(['up', '--all', '-y']))->toBe(0, $stack->output)
        ->and($stack->output)->toMatch('/  ok: kopitiam\n  ok: hungry-house\n/')
        ->and($stack->arguments())->toMatch('/demo-tenant:seed kopitiam.*request dashboard sync --tenant-id 9001.*demo-tenant:seed hungry-house.*request dashboard sync --tenant-id 9003/s');
});

it('needs no -y with --all in a dry run, which writes nothing', function (): void {
    $stack = ($this->stack)('compose');
    $stack->complete('kopitiam', 'hungry-house');

    expect($stack->run(['up', '--all', '--dry-run']))->toBe(0, $stack->output)
        ->and($stack->output)->toMatch('/  ok: kopitiam\n  ok: hungry-house\n/')
        ->and($stack->arguments())->not->toContain('demo-tenant:seed')->not->toContain('build --quiet')->not->toContain('--wait');
});

it('refuses what makes no sense, running nothing', function (array $arguments, string $message): void {
    $stack = ($this->stack)('compose');

    expect($stack->run($arguments))->toBe(2)
        ->and($stack->output)->toContain($message)
        ->and($stack->arguments())->toBe('');
})->with([
    '--all with a name' => [['up', 'kopitiam', '--all', '-y'], '--all is every Demo'],
    '--all with reset' => [['reset', '--all', '-y'], '--all is up\'s'],
    '--all with check' => [['check', '--all'], '--all is up\'s'],
    '--all with login' => [['login', '--all', '-y'], '--all is up\'s'],
    '--all without -y' => [['up', '--all'], '--all needs -y'],
    '--before-nightly with reset' => [['reset', 'kopitiam', '--before-nightly'], '--before-nightly is up\'s'],
    '--before-nightly with check' => [['check', 'kopitiam', '--before-nightly'], '--before-nightly'],
    '--before-nightly with login' => [['login', 'kopitiam', '--before-nightly'], '--before-nightly is up\'s'],
    'the flag it replaces' => [['up', 'kopitiam', '-y', '--no-batch-build'], '--before-nightly'],
    'neither a name nor --all' => [['up', '-y'], 'bin/demo-tenant up <name>'],
]);

it('leaves the Dashboard\'s Sync and batch build to the nightly with --before-nightly, and runs both without', function (): void {
    $stack = ($this->stack)('compose');
    $stack->complete();

    expect($stack->run(['up', 'kopitiam', '-y', '--before-nightly']))->toBe(0, $stack->output)
        ->and($stack->arguments())->toContain('request cdp build --wait')->not->toContain('request dashboard')
        ->and($stack->output)->toContain('--before-nightly')
        // What a Sync would have done is promised by nobody.
        ->not->toContain('its Sync adds the rest')->not->toContain('a Sync of Tenant 9001')
        ->and($stack->run(['up', 'kopitiam', '-y']))->toBe(0, $stack->output)
        ->and($stack->arguments())->toContain('request dashboard sync --tenant-id 9001 --wait')
        ->toContain('request dashboard batch_build --warehouse pool_1 --wait');
});

it('skips dev\'s check of the Dashboard with --before-nightly, which has loaded nothing there', function (): void {
    $stack = ($this->stack)('dev');
    $stack->complete();

    // A dry run, which goes on past this machine's missing runner.
    $stack->run(['up', 'kopitiam', '--dry-run']);
    expect($stack->output)->toContain('in apps/dashboard: php -d memory_limit=512M artisan demo-tenant:check kopitiam')
        ->toContain('request dashboard sync');

    $stack->run(['up', 'kopitiam', '--dry-run', '--before-nightly']);
    expect($stack->output)->toContain('in apps/cdp: php -d memory_limit=512M artisan demo-tenant:check kopitiam')
        ->toContain('create schema if not exists raw_kopitiam_genie')
        ->not->toContain('in apps/dashboard: php -d memory_limit')
        ->not->toContain('request dashboard');
});
