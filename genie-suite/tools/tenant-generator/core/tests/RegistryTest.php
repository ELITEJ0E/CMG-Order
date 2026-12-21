<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Registry\InvalidRegistry;
use Genie\TenantGenerator\Core\Registry\Registry;
use Genie\TenantGenerator\Core\Registry\RegistryEntry;

/** Writes $yaml as demo-tenants.yaml in a new temp directory and returns the file's path. */
function registryFile(string $yaml): string
{
    $path = tempDir().'/'.Registry::FILE;
    file_put_contents($path, $yaml);

    return $path;
}

const KOPITIAM_ENTRY = <<<'YAML'
    kopitiam:
      archetype: kopitiam
      random_seed: 42
      anchor: yesterday
      days: 182
      tenant_id: 9001
    YAML;

it('reads each entry, with its directory under the file\'s own directory', function (): void {
    $path = registryFile(KOPITIAM_ENTRY."\n".<<<'YAML'
        mamak-short:
          archetype: mamak
          random_seed: 7
          anchor: "2026-11-30"
          days: 28
          tenant_id: 9002
        YAML);
    $registry = Registry::fromFile($path);
    $root = realpath(dirname($path));

    expect($registry->path())->toBe($root.'/demo-tenants.yaml')
        ->and($registry->root())->toBe($root)
        ->and(array_keys($registry->entries()))->toBe(['kopitiam', 'mamak-short'])
        ->and($registry->entry('kopitiam'))->toEqual(new RegistryEntry('kopitiam', 'kopitiam', 42, 'yesterday', 182, 9001, $root.'/.demo-tenants/kopitiam'))
        ->and($registry->entry('kopitiam')->hasFixedAnchor())->toBeFalse()
        ->and($registry->entry('mamak-short')->anchor)->toBe('2026-11-30')
        ->and($registry->entry('mamak-short')->hasFixedAnchor())->toBeTrue()
        ->and($registry->entry('mamak-short')->relativeDirectory())->toBe('.demo-tenants/mamak-short')
        ->and($registry->has('mamak-short'))->toBeTrue()
        ->and($registry->has('cafe'))->toBeFalse()
        ->and($registry->forTenant(9002)?->name)->toBe('mamak-short')
        ->and($registry->forTenant(9003))->toBeNull();
});

it('takes "today" as the anchor, which is no fixed date either', function (): void {
    $entry = Registry::fromFile(registryFile(str_replace('anchor: yesterday', 'anchor: today', KOPITIAM_ENTRY)))->entry('kopitiam');

    expect($entry->anchor)->toBe(Registry::TODAY)
        ->and($entry->hasFixedAnchor())->toBeFalse()
        ->and($entry->generateCommand())->toContain('--anchor=today');
});

it('resolves an anchor against the given instant in the given time zone', function (): void {
    // 2025-06-30 20:00 UTC is already 1 July in Kuala Lumpur.
    $now = new DateTimeImmutable('2025-06-30 20:00:00', new DateTimeZone('UTC'));

    expect(Registry::resolveAnchor('today', $now, 'Asia/Kuala_Lumpur'))->toBe('2025-07-01')
        ->and(Registry::resolveAnchor('yesterday', $now, 'Asia/Kuala_Lumpur'))->toBe('2025-06-30')
        ->and(Registry::resolveAnchor('today', $now, 'UTC'))->toBe('2025-06-30')
        ->and(Registry::resolveAnchor('2026-11-30', $now, 'Asia/Kuala_Lumpur'))->toBe('2026-11-30');
});

it('refuses an unquoted date as the anchor, which YAML would roll over', function (): void {
    expect(fn () => Registry::fromFile(registryFile(str_replace('anchor: yesterday', 'anchor: 2026-02-31', KOPITIAM_ENTRY))))
        ->toThrow(InvalidRegistry::class, 'quoted date');
});

it('finds the Registry in the nearest directory above the start', function (): void {
    $path = registryFile(KOPITIAM_ENTRY);
    $nested = dirname($path).'/apps/cdp/database';
    mkdir($nested, recursive: true);

    expect(Registry::locate($nested))->toBe(realpath($path))
        ->and(Registry::find($nested)->entry('kopitiam')->directory)->toBe(realpath(dirname($path)).'/.demo-tenants/kopitiam');
});

it('says when no directory above the start holds a Registry', function (): void {
    expect(fn () => Registry::locate(tempDir()))->toThrow(InvalidRegistry::class, 'No demo-tenants.yaml in');
});

it('names the command that generates an entry', function (): void {
    expect(Registry::fromFile(registryFile(KOPITIAM_ENTRY))->entry('kopitiam')->generateCommand())
        ->toBe('php tools/tenant-generator/tenant-generator generate --archetype=kopitiam --seed=42 --anchor=yesterday --days=182 --out=.demo-tenants/kopitiam --force');
});

it('compares a generated manifest with the entry, and the anchor only when it is a date', function (): void {
    $manifest = Reader::open(generateTenant(seed: 42, anchor: '2026-11-30', days: 3))->manifest();
    $entry = fn (string $anchor, int $seed = 42, int $days = 3, string $archetype = 'kopitiam'): RegistryEntry => new RegistryEntry('kopitiam', $archetype, $seed, $anchor, $days, 9001, '/tmp/x');

    expect($entry('yesterday')->differencesFrom($manifest))->toBe([])
        ->and($entry('2026-11-30')->differencesFrom($manifest))->toBe([])
        ->and($entry('2026-11-29', seed: 7, days: 4, archetype: 'cafe')->differencesFrom($manifest))->toBe([
            'archetype is kopitiam, not cafe',
            'random_seed is 42, not 7',
            'days is 3, not 4',
            'anchor_date is 2026-11-30, not 2026-11-29',
        ]);
});

it('notices that the bundled Archetype changed since the files were generated', function (): void {
    $edited = Archetype::fromFile(editedArchetype('brand_name: Kopi Lane', 'brand_name: Kopi Lorong'));
    $directory = generateTenant(42, '2026-11-30', 3, $edited);
    $manifest = Reader::open($directory)->manifest();
    $entry = fn (string $archetype = 'kopitiam'): RegistryEntry => new RegistryEntry('kopitiam', $archetype, 42, '2026-11-30', 3, 9001, $directory);
    $bundled = Archetype::named('kopitiam')->sha256();

    expect($entry()->differencesFrom($manifest))->toBe([
        'archetype kopitiam changed since the files were generated (sha256 '.substr($edited->sha256(), 0, 12).' in the files, '.substr($bundled, 0, 12).' bundled)',
    ])
        // Another Archetype's hash would differ anyway: only the name is named.
        ->and($entry('cafe')->differencesFrom($manifest))->toBe(['archetype is kopitiam, not cafe'])
        ->and($entry()->differencesFrom(Reader::open(generateTenant(42, '2026-11-30', 3))->manifest()))->toBe([])
        // Seeders and checks read the files as they are: open() compares the parameters only.
        ->and($entry()->open()->manifest()->archetypeSha256())->toBe($edited->sha256())
        ->and(fn () => $entry()->assertMatches($manifest))->toThrow(InvalidDemoTenant::class, 'archetype kopitiam changed since the files were generated');
});

it('refuses a manifest that does not match the entry, naming each difference', function (): void {
    $manifest = Reader::open(generateTenant(seed: 42, anchor: '2026-11-30', days: 3))->manifest();
    $entry = fn (int $seed): RegistryEntry => new RegistryEntry('kopitiam', 'kopitiam', $seed, 'yesterday', 3, 9001, '/tmp/x');

    $entry(42)->assertMatches($manifest);

    expect(fn () => $entry(7)->assertMatches($manifest))
        ->toThrow(InvalidDemoTenant::class, "/tmp/x is not the Demo Tenant the Registry names 'kopitiam': random_seed is 42, not 7.");
});

it('opens the entry\'s directory only when it exists, matches the entry and verifies, else names the generate command', function (): void {
    $directory = generateTenant(seed: 42, anchor: '2026-11-30', days: 3);
    $entry = fn (string $directory, int $seed = 42): RegistryEntry => new RegistryEntry('kopitiam', 'kopitiam', $seed, '2026-11-30', 3, 9001, $directory);
    $generate = 'php tools/tenant-generator/tenant-generator generate --archetype=kopitiam --seed=42 --anchor=2026-11-30 --days=3 --out=.demo-tenants/kopitiam --force';

    expect($entry($directory)->open()->manifest()->randomSeed())->toBe(42)
        ->and(fn () => $entry($directory.'/missing')->open())->toThrow(InvalidDemoTenant::class, "No Demo Tenant 'kopitiam' at {$directory}/missing. Generate it from the repo root:\n    {$generate}")
        ->and(fn () => $entry(tempDir())->open())->toThrow(InvalidDemoTenant::class, 'is not a valid Demo Tenant: No manifest.json')
        ->and(fn () => $entry($directory, seed: 7)->open())->toThrow(InvalidDemoTenant::class, 'random_seed is 42, not 7.');

    tamper($directory, 'orders.jsonl', fn (string $orders): string => preg_replace('/"collected":(\d+)/', '"collected":1', $orders, 1));

    expect(fn () => $entry($directory)->open())->toThrow(InvalidDemoTenant::class, "{$directory} is not a valid Demo Tenant: orders.jsonl: sha256");
});

it('names the entry\'s login and its slug in the data pipeline', function (): void {
    expect((new RegistryEntry('kopitiam', 'kopitiam', 42, 'yesterday', 3, 9001, '/tmp/x'))->email())->toBe('demo-kopitiam@genie.test')
        ->and((new RegistryEntry('bubble-tea-2', 'bubble-tea', 42, 'yesterday', 3, 9002, '/tmp/y'))->slug())->toBe('bubble_tea_2');
});

it('rejects a malformed Registry', function (string $yaml, string $message): void {
    expect(fn () => Registry::fromFile(registryFile($yaml)))->toThrow(InvalidRegistry::class, $message);
})->with([
    'a Tenant ID used twice' => [KOPITIAM_ENTRY."\n".str_replace('kopitiam:', 'second:', KOPITIAM_ENTRY), 'second.tenant_id 9001 is also kopitiam\'s'],
    'a Tenant ID below 9001' => [str_replace('9001', '3', KOPITIAM_ENTRY), 'kopitiam.tenant_id must be a whole number ≥ 9001'],
    'an unknown key' => [KOPITIAM_ENTRY."\n  outlets: 3", 'kopitiam.outlets is an unknown key'],
    'a missing key' => [str_replace("  days: 182\n", '', KOPITIAM_ENTRY), 'kopitiam.days is missing'],
    'no days' => [str_replace('days: 182', 'days: 0', KOPITIAM_ENTRY), 'kopitiam.days must be a whole number ≥ 1'],
    'an unknown Archetype' => [str_replace('archetype: kopitiam', 'archetype: diner', KOPITIAM_ENTRY), 'kopitiam.archetype must be a bundled Archetype\'s name'],
    'an Archetype path' => [str_replace('archetype: kopitiam', 'archetype: ./kopitiam.yaml', KOPITIAM_ENTRY), 'kopitiam.archetype must be a bundled Archetype\'s name'],
    'another relative anchor' => [str_replace('anchor: yesterday', 'anchor: tomorrow', KOPITIAM_ENTRY), 'kopitiam.anchor must be "today", "yesterday" or a quoted date "YYYY-MM-DD"'],
    'an impossible date' => [str_replace('anchor: yesterday', 'anchor: "2026-02-30"', KOPITIAM_ENTRY), 'kopitiam.anchor must be'],
    'a negative seed' => [str_replace('random_seed: 42', 'random_seed: -1', KOPITIAM_ENTRY), 'kopitiam.random_seed must be a whole number ≥ 0'],
    'a name that is not a directory name' => [str_replace('kopitiam:', 'Kopi Lane:', KOPITIAM_ENTRY), 'Kopi Lane is not a Demo Tenant name'],
    'a list' => ['- kopitiam', 'the file must be a YAML mapping'],
    'bad YAML' => ["kopitiam: [\n", 'not valid YAML'],
]);

it('names the Demo Tenants it has when asked for another', function (): void {
    expect(fn () => Registry::fromFile(registryFile(KOPITIAM_ENTRY))->entry('cafe'))
        ->toThrow(InvalidRegistry::class, "The Registry names no Demo Tenant 'cafe' (it names: kopitiam)");
});

it('reads the repo\'s own Registry', function (): void {
    $registry = Registry::find(__DIR__);

    expect($registry->root())->toBe(realpath(dirname(__DIR__, 4)))
        ->and($registry->entry('kopitiam')->tenantId)->toBe(9001);
});
