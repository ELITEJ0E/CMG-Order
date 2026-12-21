<?php

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoTenantSeeder;
use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Check\HourlyOrderCounts;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Generation\GenerationRequest;
use Genie\TenantGenerator\Core\Generation\Generator;
use Genie\TenantGenerator\Core\Registry\Registry;
use Genie\TenantGenerator\Core\Registry\RegistryEntry;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const DEMO_TENANT = 9001;

beforeEach(function () {
    resetAnalyticsFixtures();
    resetCoreCompletedAtFixtures();
});

/**
 * A Registry with one entry, the kopitiam at seed 42, the 2 days to 2026-11-30, generated once per run into the
 * Registry's .demo-tenants/kopitiam as the CLI would. Removed when the run ends.
 */
function demoRegistry(): string
{
    static $path = null;
    if ($path !== null) {
        return $path;
    }

    $root = sys_get_temp_dir().'/dashboard-demo-tenant-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($root);
    // Not through the facade: the app is gone by shutdown.
    register_shutdown_function(fn () => (new Filesystem)->deleteDirectory($root));
    File::put("{$root}/".Registry::FILE, "kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: \"2026-11-30\"\n  days: 2\n  tenant_id: ".DEMO_TENANT."\n");
    (new Generator)->generate(new GenerationRequest(Archetype::named('kopitiam'), 42, '2026-11-30', 2), "{$root}/.demo-tenants/kopitiam");

    return $path = "{$root}/".Registry::FILE;
}

/** The Registry's entry, or the same as another Tenant ID. */
function demoEntry(int $tenantId = DEMO_TENANT): RegistryEntry
{
    $entry = Registry::fromFile(demoRegistry())->entry('kopitiam');

    return new RegistryEntry($entry->name, $entry->archetype, $entry->randomSeed, $entry->anchor, $entry->days, $tenantId, $entry->directory);
}

/** @return array<string, int> the fixture's orders completed by $through (default: all) by outlet, business date and placed hour */
function demoExpected(?DateTimeImmutable $through = null): array
{
    return HourlyOrderCounts::byPlacedHour(Reader::open(demoEntry()->directory), $through);
}

/**
 * The fixture's orders completed by $through (default: all) in core, as a Sync and a batch build leave them: the first
 * day's in core.fct_orders (a Closed Day), the last day's in core.fct_speed_orders, completed_at in naive Malaysian
 * time. Voided ones too, as the pipeline loads them.
 *
 * @return list<array<string, mixed>> the orders left out, in the order they completed
 */
function seedDemoCore(?DateTimeImmutable $through = null): array
{
    $closed = $open = $later = [];
    foreach (Reader::open(demoEntry()->directory)->orders() as $order) {
        $completed = new DateTimeImmutable($order['completed_at']);
        if ($through !== null && $completed > $through) {
            $later[] = $order;

            continue;
        }
        $row = ['order_key' => 'genie-'.$order['order_ref'], 'tenant_id' => DEMO_TENANT, 'business_date' => $order['business_date'], 'completed_at' => $completed->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))->format('Y-m-d H:i:s')];
        $order['business_date'] === '2026-11-29' ? $closed[] = [...$row, 'data_source_id' => DEMO_TENANT] : $open[] = $row;
    }
    warehouseConnection()->table('core.fct_orders')->insert($closed);
    foreach (array_chunk($open, 500) as $chunk) {
        warehouseConnection()->table('core.fct_speed_orders')->insert($chunk);
    }
    usort($later, fn (array $a, array $b): int => strcmp((new DateTimeImmutable($a['completed_at']))->format('U'), (new DateTimeImmutable($b['completed_at']))->format('U')));

    return $later;
}

/**
 * The hourly mart as the pipeline would build it from the fixture: one row per cell, with the cells' counts changed
 * as given (0 leaves a cell out), and the first cell with more than one order split across two channels.
 *
 * @param  array<string, int>  $changed  orders by HourlyOrderCounts::key()
 */
function seedDemoHourlyMart(array $changed = [], ?DateTimeImmutable $through = null): void
{
    $rows = [];
    $split = false;
    foreach ([...demoExpected($through), ...$changed] as $key => $orders) {
        $cell = HourlyOrderCounts::parts($key);
        $row = ['business_date' => $cell['business_date'], 'hour' => $cell['hour'], 'outlet_id' => $cell['outlet_id'], 'net_sales' => 0, 'channel' => 'pos'];
        if ($orders === 0) {
            continue;
        }
        if (! $split && $orders > 1) {
            $rows[] = [...$row, 'total_orders' => 1, 'channel' => 'grabfood'];
            $orders--;
            $split = true;
        }
        $rows[] = [...$row, 'total_orders' => $orders];
    }

    expect($split)->toBeTrue();
    seedHourlySalesRows(DEMO_TENANT, $rows);
}

function tenantsSequence(): int
{
    return (int) DB::scalar("select coalesce(pg_sequence_last_value(pg_get_serial_sequence('tenants', 'id')::regclass), 0)");
}

test('the seeder makes the Demo Tenant and its login, with the Archetype\'s brand name and the dev password', function () {
    Tenant::factory()->create();
    $sequence = tenantsSequence();

    $user = app(DemoTenantSeeder::class)->seedEntry(demoEntry());

    $tenant = Tenant::query()->find(DEMO_TENANT);
    expect($tenant->only(['tenant_name', 'tenant_status']))->toBe(['tenant_name' => 'Kopi Lane', 'tenant_status' => 'active'])
        ->and($user->only(['tenant_id', 'name', 'email']))->toBe(['tenant_id' => DEMO_TENANT, 'name' => 'Kopi Lane Demo', 'email' => 'demo-kopitiam@genie.test'])
        ->and(Hash::check('password', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->email_verified_at)->not->toBeNull()
        ->and(tenantsSequence())->toBe($sequence);
});

test('running the seeder twice changes nothing, and leaves the login\'s password as it is', function () {
    $seeder = app(DemoTenantSeeder::class);
    $seeder->seedEntry(demoEntry());
    User::query()->where('email', 'demo-kopitiam@genie.test')->update(['password' => Hash::make('changed')]);
    $before = [Tenant::query()->orderBy('id')->get()->toArray(), User::query()->orderBy('id')->get()->makeVisible('password')->toArray()];

    $seeder->seedEntry(demoEntry());

    expect([Tenant::query()->orderBy('id')->get()->toArray(), User::query()->orderBy('id')->get()->makeVisible('password')->toArray()])->toBe($before);
});

test('the seeder refuses a Tenant ID held under another name, and the email in another Tenant, changing nothing', function () {
    $seeder = app(DemoTenantSeeder::class);

    (new Tenant)->forceFill(['id' => DEMO_TENANT, 'tenant_name' => 'Real Restaurant', 'tenant_status' => 'active'])->save();
    expect(fn () => $seeder->seedEntry(demoEntry()))->toThrow(RuntimeException::class, 'Tenant 9001 in the Dashboard is Real Restaurant, not the Demo Tenant Kopi Lane')
        ->and(User::query()->where('email', 'demo-kopitiam@genie.test')->exists())->toBeFalse();

    $other = Tenant::factory()->create();
    User::factory()->create(['tenant_id' => $other->id, 'email' => 'demo-kopitiam@genie.test']);
    expect(fn () => $seeder->seedEntry(demoEntry(9002)))->toThrow(RuntimeException::class, "demo-kopitiam@genie.test is a user of Tenant {$other->id}")
        ->and(Tenant::query()->find(9002))->toBeNull();
});

test('the seeder refuses a Tenant ID below 9001, and production', function () {
    $seeder = app(DemoTenantSeeder::class);

    expect(fn () => $seeder->seedEntry(demoEntry(3)))->toThrow(RuntimeException::class, 'Tenant 3 is not a Demo Tenant');

    $this->app->detectEnvironment(fn (): string => 'production');

    expect(fn () => $seeder->seedEntry(demoEntry()))->toThrow(RuntimeException::class, 'never seeded or checked in production')
        ->and(Tenant::query()->find(DEMO_TENANT))->toBeNull();
});

test('the seeder warns when no file places the Demo Tenant, and prints the login', function () {
    $seeder = app(DemoTenantSeeder::class);
    $seeder->setCommand($command = Mockery::mock(Command::class));
    $command->shouldReceive('info')->once();
    $command->shouldReceive('warn')->once()->with(Mockery::pattern('/no file in data-pipeline\/tenants\/ places it\. Its file, data-pipeline\/tenants\/kopitiam\.toml/'));
    $command->shouldReceive('line')->once()->with(Mockery::pattern('/demo-kopitiam@genie\.test\n  password: password/'));

    // Tenant::created places every Tenant a test creates: take 9001's placement away again once it exists.
    Tenant::created(fn (Tenant $tenant) => placeTenant($tenant->id, null));

    $seeder->seedEntry(demoEntry());
});

test('demo-tenant:check passes when the hourly mart holds the Demo\'s completed orders by placed hour, summed over channels', function () {
    placeTenant(DEMO_TENANT);
    seedDemoCore();
    seedDemoHourlyMart();
    $expected = demoExpected();

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain(sprintf('Hourly sales: %d cells, %d orders expected, %2$d found, 0 mismatches', count($expected), array_sum($expected)))
        ->assertSuccessful();
});

test('demo-tenant:check fails on a changed cell, naming it', function () {
    placeTenant(DEMO_TENANT);
    $key = array_key_last(demoExpected());
    $cell = HourlyOrderCounts::parts($key);
    $orders = demoExpected()[$key];
    seedDemoCore();
    seedDemoHourlyMart([$key => $orders + 1]);

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain(sprintf('%s %02d %s expected %d actual %d', $cell['business_date'], $cell['hour'], $cell['outlet_id'], $orders, $orders + 1))
        ->assertFailed();
});

test('demo-tenant:check fails on an empty mart', function () {
    placeTenant(DEMO_TENANT);

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain(sprintf('orders expected, 0 found, %d mismatches', count(demoExpected())))
        ->assertFailed();
});

test('demo-tenant:check fails cleanly when no file places the Demo Tenant, or the Registry entry did not generate its directory', function () {
    placeTenant(DEMO_TENANT, null);

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain("The Dashboard can't read Tenant 9001's marts: no file in data-pipeline/tenants/ places it")
        ->assertFailed();

    $registry = dirname(demoRegistry()).'/other-'.Registry::FILE;
    File::put($registry, str_replace('random_seed: 42', 'random_seed: 7', File::get(demoRegistry())));
    // The other Registry's directory is the same .demo-tenants/kopitiam, generated with seed 42.
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('random_seed is 42, not 7. Generate it from the repo root')
        ->assertFailed();

    $this->artisan('demo-tenant:check', ['name' => 'cafe', '--registry' => demoRegistry()])
        ->expectsOutputToContain("The Registry names no Demo Tenant 'cafe'")
        ->assertFailed();
});

test('demo-tenant:check counts the files\' orders only up to the latest completed_at in core, Closed and Open Days\'', function () {
    placeTenant(DEMO_TENANT);
    $noon = new DateTimeImmutable('2026-11-30T12:00:00+08:00');
    $later = seedDemoCore($noon);
    seedDemoHourlyMart([], $noon);
    $expected = demoExpected($noon);

    expect(array_sum($expected))->toBeGreaterThan(0)->toBeLessThan(array_sum(demoExpected()))
        ->and($later)->not->toBeEmpty();
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain(sprintf('Hourly sales: %d cells, %d orders expected, %2$d found, 0 mismatches', count($expected), array_sum($expected)))
        ->assertSuccessful();

    // One more completed order in core, but not in the mart: now the files expect it.
    $next = $later[0];
    warehouseConnection()->table('core.fct_speed_orders')->insert([
        'order_key' => 'genie-'.$next['order_ref'], 'tenant_id' => DEMO_TENANT, 'business_date' => $next['business_date'],
        'completed_at' => (new DateTimeImmutable($next['completed_at']))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))->format('Y-m-d H:i:s'),
    ]);
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain('1 mismatch')
        ->assertFailed();
});

test('demo-tenant:check fails when core holds no orders for the Tenant', function () {
    placeTenant(DEMO_TENANT);
    seedDemoHourlyMart();

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain('core holds no orders for Tenant 9001')
        ->assertFailed();
});

test('demo-tenant:check compares only the files\' period: a day that slid out but is still in the mart is no mismatch', function () {
    placeTenant(DEMO_TENANT);
    seedDemoCore();
    seedDemoHourlyMart();
    // The day before the period (29–30 Nov), as the files held it before they were regenerated a day later.
    seedHourlySalesRows(DEMO_TENANT, [['business_date' => '2026-11-28', 'hour' => 10, 'outlet_id' => 'KOPI-LANE-TAMAN-TUN-DR-ISMAIL', 'net_sales' => 0, 'channel' => 'pos', 'total_orders' => 7]]);

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain(' 0 mismatches')
        ->assertSuccessful();

    seedHourlySalesRows(DEMO_TENANT, [['business_date' => '2026-11-29', 'hour' => 3, 'outlet_id' => 'KOPI-LANE-TAMAN-TUN-DR-ISMAIL', 'net_sales' => 0, 'channel' => 'pos', 'total_orders' => 1]]);
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain('2026-11-29 03 KOPI-LANE-TAMAN-TUN-DR-ISMAIL expected 0 actual 1')
        ->assertFailed();
});
