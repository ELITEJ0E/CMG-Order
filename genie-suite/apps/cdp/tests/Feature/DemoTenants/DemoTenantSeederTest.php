<?php

use App\Customer\CustomerDatabase;
use App\Customer\Members\JoinSource;
use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Models\Tenant;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Database\Seeders\DemoTenantSeeder;
use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Archetype\Area;
use Genie\TenantGenerator\Core\Archetype\Areas;
use Genie\TenantGenerator\Core\Archetype\NamedOutlet;
use Genie\TenantGenerator\Core\Check\HourlyOrderCounts;
use Genie\TenantGenerator\Core\Format\GenieIds;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Generation\GenerationRequest;
use Genie\TenantGenerator\Core\Generation\Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Support\WarehouseMarts;

const DEMO_TENANT = 9001;

/** A fresh directory under the system's temp directory, removed when the run ends. */
function demoTempDir(): string
{
    $directory = sys_get_temp_dir().'/cdp-demo-tenant-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($directory);
    register_shutdown_function(fn () => File::deleteDirectory($directory));

    return $directory;
}

/**
 * A small Demo Tenant, generated once per run and anchor: the kopitiam at seed 42, the 3 days to $anchor (default
 * 2026-11-30), with 30 customers instead of its 400.
 */
function demoTenantFixture(string $anchor = '2026-11-30'): string
{
    static $directories = [];
    if (isset($directories[$anchor])) {
        return $directories[$anchor];
    }

    $bundled = InstalledVersions::getInstallPath('genie/tenant-generator-core').'/resources/archetypes/kopitiam.yaml';
    $archetype = demoTempDir().'/kopitiam.yaml';
    File::put($archetype, str_replace('count: 400 ', 'count: 30 ', File::get($bundled), $replaced));
    expect($replaced)->toBe(1);

    $directory = demoTempDir();
    (new Generator)->generate(new GenerationRequest(Archetype::fromFile($archetype), 42, $anchor, 3), $directory);

    return $directories[$anchor] = $directory;
}

/** @return list<array<string, mixed>> every line of one of the fixture's JSONL files */
function demoRows(string $file, string $anchor = '2026-11-30'): array
{
    return array_map(fn (string $line): array => json_decode($line, true), file(demoTenantFixture($anchor)."/{$file}", FILE_IGNORE_NEW_LINES));
}

/** @return array<string, int> the Tenant's rows in each customer table the seeder writes */
function demoCounts(int $tenantId = DEMO_TENANT): array
{
    return collect(['members', 'pos_orders', 'pos_order_lines', 'pos_order_payments', 'member_rhythms', 'member_consents'])
        ->mapWithKeys(fn (string $table): array => [$table => CustomerDatabase::connection()->table($table)->where('tenant_id', $tenantId)->count()])
        ->all();
}

function demoSegments(): int
{
    return CurrentTenant::run(DEMO_TENANT, fn (): int => Segment::query()->count());
}

function demoRegistry(int $tenantId = DEMO_TENANT, string $anchor = '2026-11-30'): string
{
    $path = demoTempDir().'/demo-tenants.yaml';
    File::put($path, "kopitiam:\n  archetype: kopitiam\n  random_seed: 42\n  anchor: \"{$anchor}\"\n  days: 3\n  tenant_id: {$tenantId}\n");

    return $path;
}

/** A Registry whose kopitiam is the fixture, generated into the Registry's .demo-tenants/kopitiam as the CLI would. */
function demoRegistryWithFixture(string $anchor = '2026-11-30'): string
{
    $path = demoRegistry(anchor: $anchor);
    File::copyDirectory(demoTenantFixture($anchor), dirname($path).'/.demo-tenants/kopitiam');

    return $path;
}

/** The fixture's Members' orders in the warehouse's hourly mart, as the CDP's build through $asOf would make them. */
function demoHourlyMart(string $asOf, string $anchor = '2026-11-30'): void
{
    WarehouseMarts::refresh($asOf);
    foreach (HourlyOrderCounts::byCompletedHour(Reader::open(demoTenantFixture($anchor)), true, $asOf) as $key => $orders) {
        $cell = HourlyOrderCounts::parts($key);
        WarehouseMarts::ordersHour(['tenant_id' => DEMO_TENANT, 'outlet_id' => $cell['outlet_id'], 'business_date' => $cell['business_date'], 'hour' => $cell['hour'], 'member_orders' => $orders]);
    }
}

test('a Demo Tenant\'s customers become POS Members and its orders POS Orders, with their lines and payments', function () {
    $customers = demoRows('customers.jsonl');
    $orders = demoRows('orders.jsonl');
    $completed = array_filter($orders, fn (array $order): bool => $order['status'] === 'completed');

    expect((new DemoTenantSeeder)->seedTenant(demoTenantFixture(), DEMO_TENANT))->toBeTrue()
        ->and(Tenant::query()->find(DEMO_TENANT)?->name)->toBe('Kopi Lane')
        ->and(demoSegments() > 0)->toBeTrue()
        ->and(demoCounts())->toBe([
            'members' => 30,
            'pos_orders' => count($orders),
            'pos_order_lines' => array_sum(array_map(fn (array $order): int => count($order['lines']), $orders)),
            'pos_order_payments' => array_sum(array_map(fn (array $order): int => count($order['payments']), $orders)),
            // One per Member with a completed order: rhythms:rebuild ran.
            'member_rhythms' => count(array_unique(array_filter(array_column($completed, 'customer_ref')))),
            'member_consents' => 0,
        ]);

    CurrentTenant::run(DEMO_TENANT, function () use ($customers, $orders) {
        $members = Member::query()->get()->keyBy('phone');
        $phones = collect($customers)->mapWithKeys(fn (array $customer): array => [$customer['customer_ref'] => ltrim($customer['phone'], '+')]);
        $first = $customers[0];
        $member = $members[ltrim($first['phone'], '+')];
        $words = explode(' ', $first['name']);

        expect($member->last_name)->toBe(array_pop($words))
            ->and($member->first_name)->toBe(implode(' ', $words))
            ->and($member->email)->toBe($first['email'])
            ->and($member->birthday->toDateString())->toBe($first['date_of_birth'])
            ->and($member->join_source)->toBe(JoinSource::Pos)
            ->and($member->created_at->getTimestamp())->toBe(CarbonImmutable::parse("{$first['joined_on']} 12:00", 'Asia/Kuala_Lumpur')->getTimestamp())
            ->and(Member::query()->where('updated_at', '<', today())->exists())->toBeFalse()
            ->and(Member::query()->pluck('joined_outlet_id')->unique()->all())->toBe(['KOPI-LANE-TAMAN-TUN-DR-ISMAIL']);

        $phonesById = $members->mapWithKeys(fn (Member $member): array => [$member->id => $member->phone]);
        $rows = PosOrder::query()->get()->keyBy('pos_order_id');
        foreach ($orders as $order) {
            $row = $rows[$order['order_ref']];
            expect($row->member_id === null ? null : $phonesById[$row->member_id])
                ->toBe($order['customer_ref'] === null ? null : $phones[$order['customer_ref']])
                ->and($row->order_version)->toBe($order['status'] === 'voided' ? 2 : 1)
                ->and($row->completed_at->getTimestamp())->toBe(CarbonImmutable::parse($order['completed_at'])->getTimestamp())
                ->and($row->voided_at?->getTimestamp())->toBe($order['status'] === 'voided' ? CarbonImmutable::parse($order['completed_at'])->addMinutes(20)->getTimestamp() : null)
                ->and($row->collected)->toBe($order['totals']['collected']);
        }

        expect(PosOrder::query()->where('updated_at', '<', today())->exists())->toBeFalse()
            ->and(PosOrder::query()->pluck('outlet_id')->unique()->all())->toBe(['KOPI-LANE-TAMAN-TUN-DR-ISMAIL'])
            ->and(PosOrder::query()->where('order_version', 2)->count())->toBe(count(array_filter($orders, fn (array $order): bool => $order['status'] === 'voided')))->toBeGreaterThan(0);
    });

    $lines = CustomerDatabase::connection()->table('pos_order_lines')->where('pos_order_lines.tenant_id', DEMO_TENANT);
    $itemRefs = collect($orders)->flatMap(fn (array $order): array => array_column($order['lines'], 'item_ref'))->unique();
    expect($lines->clone()->distinct()->pluck('item_id')->sort()->values()->all())
        ->toBe($itemRefs->map(fn (string $ref): string => strtoupper(substr($ref, 4)))->sort()->values()->all())
        ->and($lines->clone()->whereNotIn('category_id', ['MAINS', 'SIDES', 'DRINKS', 'DESSERTS'])->exists())->toBeFalse()
        ->and($lines->clone()->join('pos_orders', fn ($join) => $join->on('pos_orders.tenant_id', 'pos_order_lines.tenant_id')->on('pos_orders.pos_order_id', 'pos_order_lines.pos_order_id'))
            ->whereColumn('pos_orders.order_version', '!=', 'pos_order_lines.order_version')->exists())->toBeFalse();
});

test('a delivery platform\'s orders keep their channel, are deliveries and have no Member', function () {
    $archetype = demoTempDir().'/kopitiam.yaml';
    $platforms = ['grabfood', 'shopeefood', 'foodpanda'];
    File::put($archetype, str_replace(
        [
            'count: 400 ',
            'channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }',
            'order_type_mix: { dine_in: 0.65, takeaway: 0.35 }',
        ],
        [
            'count: 30 ',
            'channel_mix: { dine_in: { qr: 0.5, kiosk: 0.5 }, delivery: { grabfood: 0.4, shopeefood: 0.4, foodpanda: 0.2 } }',
            'order_type_mix: { dine_in: 0.5, delivery: 0.5 }',
        ],
        File::get(InstalledVersions::getInstallPath('genie/tenant-generator-core').'/resources/archetypes/kopitiam.yaml'),
        $replaced,
    ));
    expect($replaced)->toBe(3);
    $directory = demoTempDir();
    (new Generator)->generate(new GenerationRequest(Archetype::fromFile($archetype), 42, '2026-11-30', 3), $directory);
    $sent = collect(file("{$directory}/orders.jsonl", FILE_IGNORE_NEW_LINES))
        ->map(fn (string $line): array => json_decode($line, true))
        ->mapWithKeys(fn (array $order): array => [$order['order_ref'] => [$order['channel'], $order['order_type']]]);

    expect((new DemoTenantSeeder)->seedTenant($directory, DEMO_TENANT))->toBeTrue();

    CurrentTenant::run(DEMO_TENANT, function () use ($platforms, $sent) {
        $stored = PosOrder::query()->get()->mapWithKeys(fn (PosOrder $order): array => [$order->pos_order_id => [$order->channel, $order->order_type]]);
        $delivered = PosOrder::query()->whereIn('channel', $platforms);

        expect($stored->sortKeys()->all())->toBe($sent->sortKeys()->all())
            ->and($stored->pluck(0)->unique()->sort()->values()->all())->toBe(['foodpanda', 'grabfood', 'kiosk', 'qr', 'shopeefood'])
            ->and($delivered->clone()->distinct()->pluck('order_type')->all())->toBe(['delivery'])
            ->and($delivered->clone()->whereNotNull('member_id')->exists())->toBeFalse()
            ->and(PosOrder::query()->whereNotNull('member_id')->exists())->toBeTrue();
    });
});

test('a Tenant that has orders gets nothing more from the same files, and one with Members but no orders is refused', function () {
    $seeder = new DemoTenantSeeder;
    $seeder->seedTenant(demoTenantFixture(), DEMO_TENANT);
    $counts = demoCounts();

    expect($seeder->seedTenant(demoTenantFixture(), DEMO_TENANT))->toBeFalse()
        ->and(demoCounts())->toBe($counts);

    $db = CustomerDatabase::connection();
    foreach (['pos_order_payments', 'pos_order_lines', 'pos_orders'] as $table) {
        $db->table($table)->where('tenant_id', DEMO_TENANT)->delete();
    }
    $counts = demoCounts();

    expect($counts['members'])->toBe(30)
        ->and($seeder->seedTenant(demoTenantFixture(), DEMO_TENANT))->toBeFalse()
        ->and(demoCounts())->toBe($counts);
});

test('it seeds only a valid Demo Tenant, only as a Demo Tenant ID, and never in production', function () {
    $seeder = new DemoTenantSeeder;

    expect(fn () => $seeder->seedTenant(demoTempDir(), DEMO_TENANT))->toThrow(RuntimeException::class, 'No manifest.json')
        ->and(fn () => $seeder->seedTenant(demoTenantFixture(), 3))->toThrow(RuntimeException::class, 'Tenant 3 is not a Demo Tenant');

    $this->app->detectEnvironment(fn (): string => 'production');

    expect(fn () => $seeder->seedTenant(demoTenantFixture(), DEMO_TENANT))->toThrow(RuntimeException::class, 'never seeded or reset in production')
        ->and(fn () => $seeder->resetTenant(DEMO_TENANT))->toThrow(RuntimeException::class, 'never seeded or reset in production')
        ->and(Tenant::query()->find(DEMO_TENANT))->toBeNull()
        ->and(demoCounts())->each->toBe(0);
});

test('demo-tenant:reset deletes the Demo\'s Members and orders and keeps the Tenant, so it seeds afresh, leaving raw_cdp to the runner\'s cdp reset_tenant', function () {
    $seeder = new DemoTenantSeeder;
    $seeder->seedTenant(demoTenantFixture(), DEMO_TENANT);
    $segments = demoSegments();

    $this->artisan('demo-tenant:reset', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain('uv run python -m runner request cdp reset_tenant --tenant-id 9001 --wait')
        ->doesntExpectOutputToContain('delete from')
        ->doesntExpectOutputToContain('psql')
        ->assertSuccessful();

    expect(demoCounts())->each->toBe(0)
        ->and(CustomerDatabase::connection()->table('member_numbers')->where('tenant_id', DEMO_TENANT)->exists())->toBeFalse()
        ->and(Tenant::query()->find(DEMO_TENANT))->not->toBeNull()
        ->and(demoSegments())->toBe($segments);

    expect($seeder->seedTenant(demoTenantFixture(), DEMO_TENANT))->toBeTrue()
        ->and(CurrentTenant::run(DEMO_TENANT, fn () => Member::query()->orderBy('number')->value('code')))->toBe('CUS-000001');
});

test('demo-tenant:reset refuses a name the Registry does not have, and any Tenant below 9001', function () {
    $this->artisan('demo-tenant:reset', ['name' => 'cafe', '--registry' => demoRegistry()])
        ->expectsOutputToContain("names no Demo Tenant 'cafe'")
        ->assertFailed();

    $this->artisan('demo-tenant:reset', ['name' => 'kopitiam', '--registry' => demoRegistry(3)])
        ->expectsOutputToContain('tenant_id must be a whole number ≥ 9001')
        ->assertFailed();

    expect(fn () => (new DemoTenantSeeder)->resetTenant(3))->toThrow(RuntimeException::class, 'Tenant 3 is not a Demo Tenant');
});

test('demo-tenant:reset stops, deleting nothing, when a table that refuses deletes holds the Tenant\'s rows', function () {
    (new DemoTenantSeeder)->seedTenant(demoTenantFixture(), DEMO_TENANT);
    $counts = demoCounts();
    CustomerDatabase::connection()->table('member_moments')->insert([
        'tenant_id' => DEMO_TENANT,
        'member_id' => CustomerDatabase::connection()->table('members')->where('tenant_id', DEMO_TENANT)->value('id'),
        'kind' => 'joined',
        'occurred_on' => '2026-11-30',
        'created_at' => now(),
    ]);

    $this->artisan('demo-tenant:reset', ['name' => 'kopitiam', '--registry' => demoRegistry()])
        ->expectsOutputToContain('member_moments')
        ->assertFailed();

    expect(demoCounts())->toBe($counts);
});

test('the CDP\'s outlet IDs are Str::slug\'s, upper case, for every outlet the bundled Archetypes can name', function () {
    $names = [];
    foreach (Archetype::available() as $archetypeName) {
        $archetype = Archetype::named($archetypeName);
        // Outlets listed by name have that name alone; the others are the brand in any of the areas.
        $names = [...$names, ...($archetype->namedOutlets() !== []
            ? array_map(fn (NamedOutlet $outlet): string => $outlet->name, $archetype->namedOutlets())
            : array_map(fn (Area $area): string => "{$archetype->brandName()} {$area->name}", Areas::named(Archetype::AREAS)->all()))];
    }
    expect($names)->toContain('Suria KLCC', 'Kopi Lane Bangsar');

    foreach ($names as $name) {
        expect(GenieIds::outletId($name))->toBe(Str::upper(Str::slug($name)));
    }
});

test('demo-tenant:check passes when the CDP holds the Demo\'s orders and its Members\' orders by hour as the files have them', function () {
    WarehouseMarts::fresh();
    (new DemoTenantSeeder)->seedTenant(demoTenantFixture(), DEMO_TENANT);
    demoHourlyMart('2026-11-29');
    $reader = Reader::open(demoTenantFixture());
    $completed = array_sum(HourlyOrderCounts::byCompletedHour($reader, false, null));
    $memberCells = HourlyOrderCounts::byCompletedHour($reader, true, '2026-11-29');
    $members = array_sum($memberCells);

    expect($members)->toBeGreaterThan(0)->toBeLessThan(array_sum(HourlyOrderCounts::byCompletedHour($reader, true, null)));

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistryWithFixture()])
        ->expectsOutputToContain("orders expected, {$completed} found, 0 mismatches")
        // One expectation per line: a line meets only one.
        ->expectsOutputToContain("Ordering Habits (Members' orders, as of 2026-11-29): ".count($memberCells)." cells, {$members} orders expected, {$members} found, 0 mismatches")
        ->assertSuccessful();
});

test('demo-tenant:check fails on a missing order, naming its cell', function () {
    WarehouseMarts::fresh();
    (new DemoTenantSeeder)->seedTenant(demoTenantFixture(), DEMO_TENANT);
    demoHourlyMart('2026-11-30');

    $db = CustomerDatabase::connection();
    $order = $db->table('pos_orders')->where('tenant_id', DEMO_TENANT)->whereNull('voided_at')->whereNull('member_id')->orderBy('pos_order_id')->first();
    foreach (['pos_order_payments', 'pos_order_lines', 'pos_orders'] as $table) {
        $db->table($table)->where('tenant_id', DEMO_TENANT)->where('pos_order_id', $order->pos_order_id)->delete();
    }
    $hour = (int) CarbonImmutable::parse($order->completed_at)->setTimezone('Asia/Kuala_Lumpur')->format('G');
    $expected = HourlyOrderCounts::byCompletedHour(Reader::open(demoTenantFixture()), false, null)[HourlyOrderCounts::key($order->outlet_id, $order->business_date, $hour)];

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistryWithFixture()])
        ->expectsOutputToContain(sprintf('%s %02d %s expected %d actual %d', $order->business_date, $hour, $order->outlet_id, $expected, $expected - 1))
        ->expectsOutputToContain('1 mismatch')
        ->assertFailed();
});

test('demo-tenant:check fails when Ordering Habits differs, is empty, or the warehouse was never built', function () {
    WarehouseMarts::fresh();
    (new DemoTenantSeeder)->seedTenant(demoTenantFixture(), DEMO_TENANT);
    $registry = demoRegistryWithFixture();

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('the CDP warehouse has never been built')
        ->assertFailed();

    WarehouseMarts::refresh('2026-11-30');
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('0 found')
        ->assertFailed();

    // The build's mart, plus one Members' order the files do not have.
    demoHourlyMart('2026-11-30');
    WarehouseMarts::ordersHour(['tenant_id' => DEMO_TENANT, 'outlet_id' => 'KOPI-LANE-TAMAN-TUN-DR-ISMAIL', 'business_date' => '2026-11-30', 'hour' => 3, 'member_orders' => 1]);
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('2026-11-30 03 KOPI-LANE-TAMAN-TUN-DR-ISMAIL expected 0 actual 1')
        ->assertFailed();
});

test('demo-tenant:check fails on an empty Tenant, and refuses a directory the Registry entry did not generate', function () {
    WarehouseMarts::fresh();
    demoHourlyMart('2026-11-30');
    $registry = demoRegistryWithFixture();

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('0 found')
        ->assertFailed();

    File::put($registry, str_replace('random_seed: 42', 'random_seed: 7', File::get($registry)));
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('random_seed is 42, not 7. Generate it from the repo root')
        ->assertFailed();
});

/** @return list<string> the Tenant's POS Order IDs */
function demoLoadedOrders(): array
{
    return CustomerDatabase::connection()->table('pos_orders')->where('tenant_id', DEMO_TENANT)->orderBy('pos_order_id')->pluck('pos_order_id')->all();
}

/**
 * @param  null|callable(array<string, mixed>): bool  $where
 * @return list<string> the IDs of the fixture's orders (with anchor $anchor) that $where keeps
 */
function demoOrderIds(string $anchor = '2026-11-30', ?callable $where = null): array
{
    $ids = array_map(fn (array $order): string => GenieIds::posOrderId($order['order_ref']), array_filter(demoRows('orders.jsonl', $anchor), $where ?? fn (): bool => true));
    sort($ids);

    return $ids;
}

test('the seeder extends a Tenant by the files\' days after its latest loaded one, then adds nothing, and the check passes after each', function () {
    WarehouseMarts::fresh();
    $check = function (string $anchor): void {
        $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistryWithFixture($anchor)])
            ->expectsOutputToContain(' 0 mismatches')
            ->assertSuccessful();
    };
    $seeder = new DemoTenantSeeder;

    // The files ending 30 Nov, today included in full.
    expect($seeder->seedTenant(demoTenantFixture(), DEMO_TENANT))->toBeTrue()
        ->and(demoLoadedOrders())->toBe(demoOrderIds());
    demoHourlyMart('2026-11-30');
    $check('2026-11-30');

    // A day later: the same Archetype and seed regenerated ending 1 Dec, the same 3 days.
    $newDay = demoOrderIds('2026-12-01', fn (array $order): bool => $order['business_date'] === '2026-12-01');
    $lines = CustomerDatabase::connection()->table('pos_order_lines')->where('tenant_id', DEMO_TENANT)->count();
    $payments = CustomerDatabase::connection()->table('pos_order_payments')->where('tenant_id', DEMO_TENANT)->count();
    $newDayRows = array_filter(demoRows('orders.jsonl', '2026-12-01'), fn (array $order): bool => $order['business_date'] === '2026-12-01');

    expect($newDay)->not->toBeEmpty()
        ->and($seeder->seedTenant(demoTenantFixture('2026-12-01'), DEMO_TENANT))->toBeTrue()
        ->and(demoLoadedOrders())->toBe(collect([...demoOrderIds(), ...$newDay])->sort()->values()->all())
        ->and(demoCounts()['members'])->toBe(30)
        ->and(CustomerDatabase::connection()->table('pos_order_lines')->where('tenant_id', DEMO_TENANT)->count())
        ->toBe($lines + array_sum(array_map(fn (array $order): int => count($order['lines']), $newDayRows)))
        ->and(CustomerDatabase::connection()->table('pos_order_payments')->where('tenant_id', DEMO_TENANT)->count())
        ->toBe($payments + array_sum(array_map(fn (array $order): int => count($order['payments']), $newDayRows)));
    // The next build, which rebuilds the mart from the Tenant's orders.
    WarehouseMarts::fresh();
    demoHourlyMart('2026-12-01', '2026-12-01');
    $check('2026-12-01');

    // The same day again: nothing.
    $counts = demoCounts();
    expect($seeder->seedTenant(demoTenantFixture('2026-12-01'), DEMO_TENANT))->toBeFalse()
        ->and(demoCounts())->toBe($counts);
    $check('2026-12-01');
});

test('demo-tenant:check compares only the files\' period: a day that slid out but is still loaded is no mismatch', function () {
    WarehouseMarts::fresh();
    (new DemoTenantSeeder)->seedTenant(demoTenantFixture(), DEMO_TENANT);
    demoHourlyMart('2026-11-30');

    // A day before the period (28–30 Nov), as the files held it before they were regenerated a day later.
    $db = CustomerDatabase::connection();
    $order = (array) $db->table('pos_orders')->select(['tenant_id', 'member_id', 'order_version', 'outlet_id', 'channel', 'order_type', 'items', 'gross', 'promotion_discount', 'voucher_discount', 'service_charge', 'tax', 'collected', 'currency', 'captured_offline', 'updated_at'])->where('tenant_id', DEMO_TENANT)->whereNull('voided_at')->where('business_date', '2026-11-28')->orderBy('pos_order_id')->first();
    $db->table('pos_orders')->insert(['pos_order_id' => 'ORD-SLID-OUT', 'business_date' => '2026-11-27', 'completed_at' => '2026-11-27T10:00:00+08:00', 'created_at' => '2026-11-27T10:00:00+08:00'] + $order);
    WarehouseMarts::ordersHour(['tenant_id' => DEMO_TENANT, 'outlet_id' => 'KOPI-LANE-TAMAN-TUN-DR-ISMAIL', 'business_date' => '2026-11-27', 'hour' => 10, 'member_orders' => 1]);

    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistryWithFixture()])
        ->expectsOutputToContain(' 0 mismatches')
        ->assertSuccessful();

    // Inside the period, the same order is a mismatch.
    $db->table('pos_orders')->where('tenant_id', DEMO_TENANT)->where('pos_order_id', 'ORD-SLID-OUT')->update(['business_date' => '2026-11-28']);
    $this->artisan('demo-tenant:check', ['name' => 'kopitiam', '--registry' => demoRegistryWithFixture()])
        ->expectsOutputToContain('1 mismatch')
        ->assertFailed();
});

/** The Registry of demoRegistryWithFixture() with a second Demo, cafe (Tenant 9005), whose files were never generated. */
function demoRegistryOfTwo(): string
{
    $path = demoRegistryWithFixture();
    File::append($path, "cafe:\n  archetype: cafe\n  random_seed: 42\n  anchor: \"2026-11-30\"\n  days: 3\n  tenant_id: 9005\n");

    return $path;
}

test('demo-tenant:seed seeds only the Demo named, whatever state the Registry\'s others are in, and a second time adds nothing', function () {
    $registry = demoRegistryOfTwo();

    $this->artisan('demo-tenant:seed', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('Seeded 30 Members')
        ->assertSuccessful();

    $counts = demoCounts();
    expect($counts['members'])->toBe(30)
        ->and($counts['pos_orders'])->toBe(count(demoRows('orders.jsonl')))
        ->and(Tenant::query()->find(9005))->toBeNull();

    $this->artisan('demo-tenant:seed', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('Nothing was added')
        ->assertSuccessful();
    expect(demoCounts())->toBe($counts);
});

test('demo-tenant:seed fails, writing nothing, for a Demo without files, a name the Registry does not have, and production', function () {
    $registry = demoRegistryOfTwo();

    $this->artisan('demo-tenant:seed', ['name' => 'cafe', '--registry' => $registry])
        // The whole message is one write, which meets only one expectation: the command that makes the files.
        ->expectsOutputToContain('generate --archetype=cafe --seed=42')
        ->assertFailed();
    $this->artisan('demo-tenant:seed', ['name' => 'bubble-tea', '--registry' => $registry])
        ->expectsOutputToContain("names no Demo Tenant 'bubble-tea'")
        ->assertFailed();

    $this->app->detectEnvironment(fn (): string => 'production');
    $this->artisan('demo-tenant:seed', ['name' => 'kopitiam', '--registry' => $registry])
        ->expectsOutputToContain('never seeded or reset in production')
        ->assertFailed();

    expect(Tenant::query()->whereIn('id', [DEMO_TENANT, 9005])->exists())->toBeFalse()
        ->and(demoCounts())->each->toBe(0);
});

test('db:seed cannot name a Demo, so it refuses and says which command does', function () {
    expect(fn () => $this->artisan('db:seed', ['--class' => DemoTenantSeeder::class])->run())
        ->toThrow(RuntimeException::class, 'php artisan demo-tenant:seed <name>');
    expect(Tenant::query()->find(DEMO_TENANT))->toBeNull();
});
