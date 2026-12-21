<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

afterEach(fn () => Carbon::setTestNow());

/** A Registry file in a directory of its own, with the given YAML. */
function registryFile(string $yaml): string
{
    $root = tempPath();
    mkdir($root);
    file_put_contents("{$root}/demo-tenants.yaml", $yaml);

    return "{$root}/demo-tenants.yaml";
}

it('prints an entry as KEY=value lines for bash, resolving yesterday in the Archetype\'s time zone', function (): void {
    // 2025-06-30 20:00 UTC is already 1 July in Kuala Lumpur, so yesterday there is 30 June.
    Carbon::setTestNow(Carbon::parse('2025-06-30 20:00:00', 'UTC'));
    $registry = registryFile("bubble-tea-2:\n  archetype: kopitiam\n  random_seed: 7\n  anchor: yesterday\n  days: 182\n  tenant_id: 9002\n");

    $this->artisan('registry', ['name' => 'bubble-tea-2', '--registry' => $registry])
        ->expectsOutput('NAME=bubble-tea-2')
        ->expectsOutput('TENANT_ID=9002')
        ->expectsOutput('ARCHETYPE=kopitiam')
        ->expectsOutput('SEED=7')
        ->expectsOutput('DAYS=182')
        ->expectsOutput('ANCHOR=yesterday')
        ->expectsOutput('RESOLVED_ANCHOR=2025-06-30')
        ->expectsOutput('YESTERDAY=2025-06-30')
        ->expectsOutput('DIRECTORY=.demo-tenants/bubble-tea-2')
        ->expectsOutput('SLUG=bubble_tea_2')
        ->expectsOutput('EMAIL=demo-bubble-tea-2@genie.test')
        ->expectsOutput("BRAND='Kopi Lane'")
        ->assertExitCode(0);
});

it('resolves today in the Archetype\'s time zone', function (): void {
    // 2025-06-30 20:00 UTC is already 1 July in Kuala Lumpur.
    Carbon::setTestNow(Carbon::parse('2025-06-30 20:00:00', 'UTC'));
    $registry = registryFile("kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: today\n  days: 182\n  tenant_id: 9001\n");

    $this->artisan('registry', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutput('ANCHOR=today')
        ->expectsOutput('RESOLVED_ANCHOR=2025-07-01')
        ->expectsOutput('YESTERDAY=2025-06-30')
        ->assertExitCode(0);
});

it('prints a fixed anchor as written, and with --generate-command only the command that generates the entry', function (): void {
    $registry = registryFile("kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: \"2026-11-30\"\n  days: 3\n  tenant_id: 9001\n");

    $this->artisan('registry', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutput('ANCHOR=2026-11-30')
        ->expectsOutput('RESOLVED_ANCHOR=2026-11-30')
        ->assertExitCode(0);

    $this->artisan('registry', ['name' => 'kopitiam', '--registry' => $registry, '--generate-command' => true])
        ->expectsOutput('php tools/tenant-generator/tenant-generator generate --archetype=kopitiam --seed=42 --anchor=2026-11-30 --days=3 --out=.demo-tenants/kopitiam --force')
        ->doesntExpectOutputToContain('NAME=')
        ->assertExitCode(0);
});

it('reads the repo root\'s Registry by default', function (): void {
    $this->artisan('registry', ['name' => 'kopitiam'])
        ->expectsOutput('TENANT_ID=9001')
        ->assertExitCode(0);
});

it('prints only the names with --names, one a line, in the file\'s order', function (): void {
    $entry = fn (string $name, int $tenantId): string => "{$name}:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: today\n  days: 3\n  tenant_id: {$tenantId}\n";
    $registry = registryFile($entry('kopitiam', 9003).$entry('cafe', 9001));

    expect(Artisan::call('registry', ['--names' => true, '--registry' => $registry]))->toBe(0)
        ->and(Artisan::output())->toBe("kopitiam\ncafe\n");
});

it('takes a name or --names, not both and not neither', function (array $arguments): void {
    $this->artisan('registry', $arguments)
        ->expectsOutputToContain('Give a Demo Tenant\'s name, or --names')
        ->doesntExpectOutputToContain('NAME=')
        ->assertExitCode(1);
})->with(['neither' => [[]], 'both' => [['name' => 'kopitiam', '--names' => true]]]);

it('fails on a name the Registry does not have, listing the ones it has', function (): void {
    $registry = registryFile("kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: yesterday\n  days: 3\n  tenant_id: 9001\n");

    $this->artisan('registry', ['name' => 'cafe', '--registry' => $registry])
        ->expectsOutputToContain("The Registry names no Demo Tenant 'cafe' (it names: kopitiam)")
        ->doesntExpectOutputToContain('NAME=')
        ->assertExitCode(1);
});

it('prints how a generated Demo Tenant differs from the entry, one line each, the changed Archetype included', function (): void {
    $registry = registryFile("kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: \"2026-11-30\"\n  days: 3\n  tenant_id: 9001\n");
    $out = tempPath();
    $this->artisan('generate', ['--seed' => 42, '--anchor' => '2026-11-30', '--days' => 3, '--out' => $out])->assertExitCode(0);

    $this->artisan('registry', ['name' => 'kopitiam', '--registry' => $registry, '--differences' => $out])
        ->doesntExpectOutputToContain('NAME=')
        ->doesntExpectOutputToContain(', not ')
        ->doesntExpectOutputToContain('changed since')
        ->assertExitCode(0);

    $edited = tempPath();
    mkdir($edited);
    $bundled = dirname(__DIR__, 2).'/core/resources/archetypes/kopitiam.yaml';
    file_put_contents("{$edited}/kopitiam.yaml", str_replace('brand_name: Kopi Lane', 'brand_name: Kopi Lorong', file_get_contents($bundled)));
    $this->artisan('generate', ['--archetype' => "{$edited}/kopitiam.yaml", '--seed' => 7, '--anchor' => '2026-11-30', '--days' => 3, '--out' => $out, '--force' => true])->assertExitCode(0);

    $this->artisan('registry', ['name' => 'kopitiam', '--registry' => $registry, '--differences' => $out])
        ->expectsOutput('random_seed is 7, not 42')
        ->expectsOutputToContain('archetype kopitiam changed since the files were generated (sha256 '.substr(hash_file('sha256', "{$edited}/kopitiam.yaml"), 0, 12).' in the files, '.substr(hash_file('sha256', $bundled), 0, 12).' bundled)')
        ->assertExitCode(0);
});

it('fails with --differences on a directory that holds no Demo Tenant', function (): void {
    $registry = registryFile("kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: yesterday\n  days: 3\n  tenant_id: 9001\n");
    $empty = tempPath();
    mkdir($empty);

    $this->artisan('registry', ['name' => 'kopitiam', '--registry' => $registry, '--differences' => $empty])
        ->expectsOutputToContain('is not a valid Demo Tenant: No manifest.json')
        ->assertExitCode(1);
});
