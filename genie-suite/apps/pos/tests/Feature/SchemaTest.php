<?php

use App\Database\PrepareSchemas;
use App\Domain\Order\OrderDocument;
use App\Domain\Staff\Role;
use App\Models\Item;
use App\Sync\ChangeFeed;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A scratch database on the test server, signed in to with search_path `pos` as the app's connection is. Dropped
 * after each test.
 */
function scratchDatabase(): Connection
{
    $server = config('database.connections.'.config('database.default'));
    $name = $server['database'].'_schemas';
    config([
        'database.connections.scratch_admin' => $server,
        'database.connections.scratch' => [...$server, 'database' => $name],
    ]);
    DB::connection('scratch_admin')->statement("drop database if exists \"{$name}\" with (force)");
    DB::connection('scratch_admin')->statement("create database \"{$name}\"");

    return DB::connection('scratch');
}

// The migration tests sync orders through the terminal API, which checks the device's Tenant in the directory.
beforeEach(fn () => fakeBackOffice());

afterEach(function () {
    if (config('database.connections.scratch') === null) {
        return;
    }

    DB::purge('scratch');
    DB::connection('scratch_admin')->statement('drop database if exists "'.config('database.connections.scratch.database').'" with (force)');
    DB::purge('scratch_admin');
});

/**
 * @return list<string> the schemas in the connection's database that are not Postgres's own
 */
function schemasIn(Connection $connection): array
{
    return $connection->table('pg_namespace')
        ->where('nspname', 'not like', 'pg\_%')
        ->where('nspname', '<>', 'information_schema')
        ->orderBy('nspname')
        ->pluck('nspname')
        ->all();
}

test('the POS keeps its tables in schema pos, and has no public schema', function () {
    $connection = DB::connection();
    $tables = $connection->table('pg_tables')->where('schemaname', 'not like', 'pg\_%')
        ->where('schemaname', '<>', 'information_schema')->distinct()->pluck('schemaname')->all();

    expect($tables)->toBe(['pos'])
        ->and(schemasIn($connection))->toBe(['pos'])
        ->and($connection->scalar('select current_schema()'))->toBe('pos')
        ->and($connection->getSchemaBuilder()->hasTable('migrations'))->toBeTrue();
});

test('a new database gets schema pos and loses public; a second run changes nothing', function () {
    $connection = scratchDatabase();

    expect(PrepareSchemas::prepare($connection))->toBe('created')
        ->and(schemasIn($connection))->toBe(['pos'])
        ->and(PrepareSchemas::prepare($connection))->toBe('ready')
        ->and(schemasIn($connection))->toBe(['pos']);
});

test('a session that sets no search_path of its own finds schema pos', function () {
    $connection = scratchDatabase();
    PrepareSchemas::prepare($connection);

    config(['database.connections.scratch.search_path' => null]);
    DB::purge('scratch');

    expect(DB::connection('scratch')->scalar('select current_schema()'))->toBe('pos');
});

test('anything in public stops the prepare, rather than being lost', function () {
    $connection = scratchDatabase();
    $connection->statement('create table public.left_behind (id int)');

    expect(fn () => PrepareSchemas::prepare($connection))->toThrow(RuntimeException::class, 'has objects in public');
    expect(schemasIn($connection))->toBe(['public']);
});

test('migration 000010 gives the orders stored before it the dine-in keys, and takes them back on the way down', function () {
    $this->outlet = outlet();
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    sendCommands($token, openWith(1, (string) Str::uuid7(), [soldLine($wedges, 2)]))->assertOk();
    $stored = fn (): array => json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $synced = $stored();
    $migration = require database_path('migrations/2026_12_10_000010_create_table_service.php');

    // Down: the order as B8 stored it.
    $migration->down();
    expect(array_diff_key($synced, $stored()))->toEqual(['table_id' => null, 'guests' => null, 'seated_at' => null, 'rounds' => [], 'bill_printed_at' => null, 'bill_printed_by' => null, 'merged_into' => null])
        ->and(array_keys(array_diff_key($synced['lines'][0], $stored()['lines'][0])))->toBe(['round_id', 'void_reason'])
        ->and(Schema::hasTable('table_leases'))->toBeFalse();

    // Up: the B9 keys, empty, and a document the reducer reads.
    $migration->up();
    expect($stored())->toEqual($synced)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($synced)
        ->and(Schema::hasColumns('orders', ['table_id', 'guests', 'seated_at', 'bill_printed_at', 'bill_printed_by', 'merged_into']))->toBeTrue()
        ->and(Schema::hasColumns('order_lines', ['round_id', 'void_reason']))->toBeTrue()
        ->and(Schema::hasColumns('commands', ['source_order_id', 'source_order_revision']))->toBeTrue()
        ->and(Schema::getColumnType('orders', 'note'))->toBe('text')
        ->and(Schema::hasTable('table_leases'))->toBeTrue();
});

test('migration 000011 gives the orders stored before it the split keys, and takes them back on the way down', function () {
    $this->outlet = outlet();
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $orderId = (string) Str::uuid7();
    // 2 wedges: RM23.60 + RM1.42 SST = RM25.02 by card, completed, and its receipt printed.
    sendCommands($token, [
        ...openWith(1, $orderId, [soldLine($wedges, 2)]),
        paymentTaken(3, $orderId, 'card', 2502),
        envelope(4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => takeawayBill(2360), 'receipt_token' => receiptToken()]),
        receiptRequested(5, $orderId, 'print'),
    ])->assertOk();
    $stored = fn (): array => json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $synced = $stored();
    $migration = require database_path('migrations/2026_12_10_000011_create_split_bills.php');

    // Down: the order as B9 stored it.
    $migration->down();
    expect(array_diff_key($synced, $stored()))->toEqual(['split' => null])
        ->and(array_keys(array_diff_key($synced['payments'][0], $stored()['payments'][0])))->toBe(['part_id', 'receipt_token'])
        ->and(array_keys(array_diff_key($synced['receipts'][0], $stored()['receipts'][0])))->toBe(['payment_id'])
        ->and(Schema::hasColumns('payments', ['part_id']))->toBeFalse()
        ->and(Schema::hasColumns('receipt_emails', ['payment_id']))->toBeFalse();

    // Up: the B10 keys, empty, and a document the reducer reads.
    $migration->up();
    expect($stored())->toEqual($synced)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($synced)
        ->and(Schema::hasColumns('payments', ['part_id', 'receipt_token']))->toBeTrue()
        ->and(Schema::hasColumns('receipt_emails', ['payment_id']))->toBeTrue();
});

test('migration 000012 gives the orders stored before it no member, and takes the key back on the way down', function () {
    $this->outlet = outlet();
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    sendCommands($token, openWith(1, (string) Str::uuid7(), [soldLine($wedges, 2)]))->assertOk();
    $stored = fn (): array => json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $synced = $stored();
    $migration = require database_path('migrations/2026_12_10_000012_create_members.php');

    // Down: the order as B10 stored it.
    $migration->down();
    expect(array_diff_key($synced, $stored()))->toEqual(['member' => null])
        ->and(Schema::hasColumns('orders', ['member_id']))->toBeFalse()
        ->and(Schema::hasTable('member_captures'))->toBeFalse()
        ->and(Schema::hasTable('cdp_outbox'))->toBeFalse();

    // Up: no member, and a document the reducer reads.
    $migration->up();
    expect($stored())->toEqual($synced)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($synced)
        ->and(Schema::hasColumns('orders', ['member_id']))->toBeTrue()
        ->and(Schema::hasColumns('member_captures', ['order_id', 'command_id', 'phone', 'first_name', 'email', 'consent', 'asked_by', 'captured_at']))->toBeTrue()
        ->and(Schema::hasColumns('cdp_outbox', ['event_id', 'event_type', 'order_id', 'order_version', 'refund_id', 'occurred_at', 'payload', 'fingerprint', 'status', 'attempts', 'next_attempt_at', 'give_up_at', 'last_error', 'delivered_at']))->toBeTrue();
});

test('migration 000013 takes the rounds stored before it as collected and their sent lines as served, and back on the way down', function () {
    $this->outlet = outlet();
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [
            ['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180],
            ['code' => 'SID-004', 'category' => 'SIDES', 'name' => 'Onion Rings', 'price' => 990],
        ],
    ]);
    [$wedges, $rings] = CurrentTenant::run(3, fn () => Item::query()->orderBy('code')->get()->all());
    $orderId = (string) Str::uuid7();
    $sent = ['line_id' => (string) Str::uuid7(), ...soldLine($wedges, 2)];
    $unsent = ['line_id' => (string) Str::uuid7(), ...soldLine($rings)];
    sendCommands($token, [
        ...dineInWith(1, $orderId, floorTable($this->outlet, 'T3')->id, [$sent, $unsent]),
        roundSent(3, $orderId, [$sent['line_id']]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted']);
    $stored = fn (): array => json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $fed = fn (): array => json_decode(DB::table('changes')->where('record_type', 'order')->orderByDesc('id')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $lineStatuses = fn (): array => DB::table('order_lines')->orderBy('position')->pluck('status')->all();
    $synced = $stored();
    expect($synced['rounds'][0]['status'])->toBe('new')
        ->and(DB::table('orders')->value('in_kitchen'))->toBeTrue();
    $migration = require database_path('migrations/2026_12_10_000013_create_kitchen_status.php');

    // Down: the order as B11 stored it, in the feed too.
    $migration->down();
    $round = array_diff_key($synced['rounds'][0], ['status' => null, 'status_at' => null]);
    expect($stored())->toEqual([...$synced, 'rounds' => [$round]])
        ->and($fed()['rounds'])->toEqual([$round])
        ->and($lineStatuses())->toBe(['sent', 'unsent'])
        ->and(Schema::hasColumns('orders', ['in_kitchen']))->toBeFalse()
        ->and(Schema::hasColumns('item_availability', ['changed_by']))->toBeFalse();

    // Up: a round from before the Queue was made and handed over long ago, its sent lines served.
    $migration->up();
    $widened = [
        ...$synced,
        'rounds' => [[...$synced['rounds'][0], 'status' => 'collected', 'status_at' => $synced['rounds'][0]['sent_at']]],
        'lines' => [[...$synced['lines'][0], 'status' => 'served'], $synced['lines'][1]],
    ];
    expect($stored())->toEqual($widened)
        ->and($fed())->toEqual($widened)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($widened)
        ->and($lineStatuses())->toBe(['served', 'unsent'])
        ->and(DB::table('orders')->value('in_kitchen'))->toBeFalse()
        ->and(Schema::hasColumns('item_availability', ['changed_by']))->toBeTrue();
});

test('migration 000014 gives the orders stored before it the change that last wrote them, and takes it back on the way down', function () {
    $this->outlet = outlet();
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    [$first, $second] = [(string) Str::uuid7(), (string) Str::uuid7()];
    sendCommands($token, [
        ...openWith(1, $first, [soldLine($wedges)], 1),
        ...openWith(3, $second, [soldLine($wedges, 2)], 2),
        envelope(5, 'OrderHeld', ['order_id' => $first]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 5, 'accepted'));
    $lastChange = fn (string $orderId): int => (int) DB::table('changes')->where('record_type', 'order')->where('record_id', $orderId)->max('number');
    $stored = fn (): array => DB::table('orders')->orderBy('id')->pluck('last_change', 'id')->all();
    $written = [$first => $lastChange($first), $second => $lastChange($second)];
    expect($stored())->toEqual($written)
        ->and($written[$first])->toBeGreaterThan($written[$second]);
    $migration = require database_path('migrations/2026_12_10_000014_create_pipeline_reads.php');

    // Down: the orders as B12a stored them.
    $migration->down();
    expect(Schema::hasColumns('orders', ['last_change']))->toBeFalse();

    // Up: each order's last change in the feed; an open one whose changes are gone has 0, served once written again.
    DB::table('changes')->where('record_id', $second)->delete();
    $migration->up();
    expect($stored())->toEqual([$first => $written[$first], $second => 0])
        ->and(Schema::hasColumns('orders', ['last_change']))->toBeTrue()
        ->and(Schema::hasIndex('orders', ['outlet_id', 'last_change']))->toBeTrue()
        ->and(Schema::hasIndex('refunds', ['outlet_id', 'change_number']))->toBeTrue();
});

test('migration 000015 gives the orders stored before it no training session, and takes training back on the way down', function () {
    $this->outlet = outlet();
    [$device, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    $farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $real = (string) Str::uuid7();
    sendCommands($token, [
        ...openWith(1, $real, [soldLine($wedges, 2)]),
        [...trainingStarted(3), 'staff_id' => $farid->id],
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 3, 'accepted'));
    $stored = fn (): array => json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $changed = fn (): array => DB::table('changes')->where('record_type', 'order')->where('record_id', $real)->orderBy('number')
        ->pluck('document')->map(fn (string $document) => json_decode($document, true, flags: JSON_THROW_ON_ERROR))->all();
    [$synced, $feed] = [$stored(), $changed()];
    expect($synced['training_session_id'])->toBeNull();
    // B15r's migration first: it drops what 000015's down takes back.
    $practice = require database_path('migrations/2026_12_10_000017_keep_practice_orders_on_the_tablet.php');
    $practice->down();
    $migration = require database_path('migrations/2026_12_10_000015_create_training.php');

    // Down: the orders and the feed as B13a stored them; training and the device's mode gone.
    $migration->down();
    expect(array_diff_key($synced, $stored()))->toEqual(['training_session_id' => null])
        ->and(array_map(fn (array $document) => array_key_exists('training_session_id', $document), $changed()))->toBe([false, false])
        ->and(Schema::hasTable('training_sessions'))->toBeFalse()
        ->and(Schema::hasTable('training_orders'))->toBeFalse()
        ->and(Schema::hasColumns('devices', ['training_session_id']))->toBeFalse()
        ->and(Schema::hasColumns('changes', ['visible_to_device_id']))->toBeFalse();

    // Up: no training session on a real order, and a document the reducer reads.
    $migration->up();
    expect($stored())->toEqual($synced)
        ->and($changed())->toEqual($feed)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($synced)
        ->and(Schema::hasColumns('training_sessions', ['outlet_id', 'counter_id', 'device_id', 'started_by', 'approved_by', 'started_at', 'ended_at', 'ended_by', 'flagged', 'changed_at', 'revision', 'document']))->toBeTrue()
        ->and(Schema::hasColumns('devices', ['training_session_id']))->toBeTrue()
        ->and(DB::table('devices')->where('id', $device->id)->value('training_session_id'))->toBeNull();
    $practice->up();
});

test('migration 000016 gives the orders stored before it no tax invoice, and takes tax invoices back on the way down', function () {
    $this->outlet = outlet();
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    supplier($this->outlet);
    $plain = (string) Str::uuid7();
    $requested = (string) Str::uuid7();
    sendCommands($token, [
        ...openWith(1, $plain, [soldLine($wedges, 2)]),
        ...openWith(3, $requested, [soldLine($wedges)], 422),
        taxInvoiceRequested(5, $requested, staffId: $this->farid->id),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 5, 'accepted'));
    $stored = fn (): array => json_decode(DB::table('orders')->where('id', $plain)->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $changed = fn (): array => DB::table('changes')->where('record_type', 'order')->where('record_id', $plain)->orderBy('number')
        ->pluck('document')->map(fn (string $document) => json_decode($document, true, flags: JSON_THROW_ON_ERROR))->all();
    [$synced, $feed] = [$stored(), $changed()];
    expect($synced['tax_invoice'])->toBeNull()
        ->and(DB::table('changes')->where('record_type', 'tax_invoice')->count())->toBe(1);
    // B14c's and B15r's migrations first: 000019's tables reference tax invoices; 000016 writes to the training
    // ledger 000017 drops.
    $consolidate = require database_path('migrations/2026_12_10_000019_consolidate_einvoices.php');
    $consolidate->down();
    $practice = require database_path('migrations/2026_12_10_000017_keep_practice_orders_on_the_tablet.php');
    $practice->down();
    $migration = require database_path('migrations/2026_12_10_000016_create_tax_invoices.php');

    // Down: the orders and the feed as B15 stored them; suppliers, invoices, their outbox and feed changes gone.
    $migration->down();
    expect(array_diff_key($synced, $stored()))->toEqual(['tax_invoice' => null])
        ->and(array_map(fn (array $document) => array_key_exists('tax_invoice', $document), $changed()))->toBe([false, false])
        ->and(DB::table('changes')->where('record_type', 'tax_invoice')->count())->toBe(0)
        ->and(Schema::hasTable('suppliers'))->toBeFalse()
        ->and(Schema::hasTable('tax_invoices'))->toBeFalse()
        ->and(Schema::hasTable('einvoice_counters'))->toBeFalse()
        ->and(Schema::hasTable('einvoice_outbox'))->toBeFalse()
        ->and(Schema::hasColumns('outlets', ['supplier_id']))->toBeFalse();

    // Up: no tax invoice on an order from before, and a document the reducer reads.
    $migration->up();
    expect($stored())->toEqual($synced)
        ->and($changed())->toEqual($feed)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($synced)
        ->and(Schema::hasColumns('suppliers', ['tenant_id', 'name', 'tin', 'id_type', 'id_value', 'sst_no', 'tourism_tax_no', 'msic_code', 'business_activity', 'address', 'phone', 'email', 'einvoicing', 'client_id', 'client_secret']))->toBeTrue()
        ->and(Schema::hasColumns('tax_invoices', ['tenant_id', 'supplier_id', 'outlet_id', 'order_id', 'refund_id', 'kind', 'references_id', 'number', 'status', 'buyer', 'document', 'document_hash', 'total', 'requested_by', 'approved_by', 'command_id', 'issued_at', 'submission_uid', 'lhdn_uuid', 'long_id', 'validation_url', 'validated_at', 'cancelled_at', 'problem', 'view_token']))->toBeTrue()
        ->and(Schema::hasColumns('einvoice_counters', ['supplier_id', 'series', 'year', 'last']))->toBeTrue()
        ->and(Schema::hasColumns('einvoice_outbox', ['tenant_id', 'tax_invoice_id', 'action', 'status', 'attempts', 'next_attempt_at', 'give_up_at', 'last_error', 'delivered_at']))->toBeTrue()
        ->and(Schema::hasColumns('outlets', ['supplier_id']))->toBeTrue();
    $practice->up();
    $consolidate->up();
});

test('migration 000017 deletes the practice orders with their commands and changes, keeps the sessions, and drops the ledger and the per-device feed', function () {
    $this->outlet = outlet();
    $counter = counter($this->outlet);
    [$device, $token] = pairedDevice($counter);
    $this->aisyah = staffMember($this->outlet);
    $farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $real = (string) Str::uuid7();
    $session = (string) Str::uuid7();
    sendCommands($token, [
        ...openWith(1, $real, [soldLine($wedges, 2)]),
        [...trainingStarted(3, $session), 'staff_id' => $farid->id],
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 3, 'accepted'));
    $migration = require database_path('migrations/2026_12_10_000017_keep_practice_orders_on_the_tablet.php');

    // The database as B15 left it: a practice order in its ledger, its two commands (the second a merge naming it as
    // the source), its change on its device's feed only, and the session's change on that device's feed too.
    $migration->down();
    $practice = (string) Str::uuid7();
    $document = [...json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR), 'id' => $practice, 'display_number' => 'TR-T1-0001', 'training_session_id' => $session];
    $base = ['tenant_id' => 3, 'outlet_id' => $this->outlet->id, 'device_id' => $device->id];
    DB::table('training_orders')->insert([...$base, 'id' => $practice, 'counter_id' => $counter->id, 'training_session_id' => $session, 'type' => 'takeaway', 'number' => 1,
        'display_number' => 'TR-T1-0001', 'business_date' => '2026-12-10', 'status' => 'open', 'total' => 2502, 'opened_at' => now(), 'changed_at' => now(), 'revision' => 2,
        'last_change' => 0, 'document' => json_encode($document)]);
    foreach ([[4, 'OrderOpened', $practice, null], [5, 'OrdersMerged', (string) Str::uuid7(), $practice]] as [$sequence, $type, $orderId, $sourceId]) {
        DB::table('commands')->insert([...$base, 'id' => (string) Str::uuid7(), 'sequence' => $sequence, 'type' => $type, 'envelope' => '{}', 'status' => 'accepted',
            'order_id' => $orderId, 'source_order_id' => $sourceId, 'received_at' => now()]);
    }
    $kept = DB::table('changes')->orderBy('number')->pluck('record_type', 'record_id')->all();
    DB::table('changes')->insert([...array_diff_key($base, ['device_id' => true]), 'number' => app(ChangeFeed::class)->head($this->outlet->id) + 1, 'record_type' => 'order', 'record_id' => $practice,
        'document' => json_encode($document), 'visible_to_device_id' => $device->id, 'created_at' => now()]);
    DB::table('changes')->where('record_type', 'training_session')->update(['visible_to_device_id' => $device->id]);
    $commands = DB::table('commands')->count();

    // Up: the practice order, its commands and its change gone; the session and its change, the real order's, kept.
    $migration->up();
    expect(DB::table('commands')->count())->toBe($commands - 2)
        ->and(DB::table('commands')->where('order_id', $practice)->orWhere('source_order_id', $practice)->count())->toBe(0)
        ->and(DB::table('changes')->orderBy('number')->pluck('record_type', 'record_id')->all())->toBe($kept)
        ->and($kept[$session])->toBe('training_session')
        ->and(DB::table('training_sessions')->pluck('id')->all())->toBe([$session])
        ->and(Schema::hasTable('training_orders'))->toBeFalse()
        ->and(Schema::hasColumns('changes', ['visible_to_device_id']))->toBeFalse();

    // Down: the ledger and the column back, empty.
    $migration->down();
    expect(Schema::hasColumns('training_orders', ['outlet_id', 'counter_id', 'device_id', 'training_session_id', 'type', 'number', 'display_number', 'business_date', 'status', 'in_kitchen', 'total', 'opened_at', 'closed_at', 'changed_at', 'revision', 'last_change', 'document']))->toBeTrue()
        ->and(DB::table('training_orders')->count())->toBe(0)
        ->and(Schema::hasColumns('changes', ['visible_to_device_id']))->toBeTrue()
        ->and(DB::table('changes')->whereNotNull('visible_to_device_id')->count())->toBe(0);
    $migration->up();
});

test('migration 000018 gives each Tenant the default tender options and each payment its provider\'s name, and takes them back on the way down', function () {
    $this->outlet = outlet();
    outlet(4);
    [, $token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $orderId = (string) Str::uuid7();
    // As a till before B4b named it: the name it showed, which was all it sent.
    sendCommands($token, [
        ...openWith(1, $orderId, [soldLine($wedges, 2)]),
        paymentTaken(3, $orderId, 'card', 1000, more: ['provider' => 'VISA', 'provider_name' => 'VISA', 'approval_code' => '482913']),
        paymentTaken(4, $orderId, 'duitnow', 1502, more: ['reference' => 'DN-20261210-0001']),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 4, 'accepted'));
    $stored = fn (): array => json_decode(DB::table('orders')->value('document'), true, flags: JSON_THROW_ON_ERROR);
    $changed = fn (): array => DB::table('changes')->where('record_type', 'order')->where('record_id', $orderId)->orderBy('number')
        ->pluck('document')->map(fn (string $document) => json_decode($document, true, flags: JSON_THROW_ON_ERROR))->all();
    $payments = fn (): array => DB::table('payments')->orderBy('tender')->get(['tender', 'provider', 'provider_name'])->map(fn ($row) => (array) $row)->all();
    $options = fn (int $tenantId): array => DB::table('tender_options')->where('tenant_id', $tenantId)->orderBy('sort')->get(['code', 'tender', 'name', 'sort', 'active'])->map(fn ($row) => (array) $row)->all();
    $revision = fn (): int => (int) DB::table('outlets')->where('id', $this->outlet->id)->value('catalog_revision');
    [$synced, $feed, $defaults] = [$stored(), $changed(), $options(3)];
    expect(array_column($synced['payments'], 'provider_name'))->toBe(['VISA', null])
        ->and($defaults)->toHaveCount(9)
        ->and($options(4))->toEqual($defaults);
    $migration = require database_path('migrations/2026_12_10_000018_create_tender_options.php');

    // Down: the orders, the feed and the payments as B15r stored them; the options and the switches gone.
    $migration->down();
    $before = $revision();
    expect(array_map(fn (array $payment) => array_key_exists('provider_name', $payment), $stored()['payments']))->toBe([false, false])
        ->and(collect($changed())->flatMap(fn (array $document) => $document['payments'])->contains(fn (array $payment) => array_key_exists('provider_name', $payment)))->toBeFalse()
        ->and(array_column($stored()['payments'], 'provider'))->toBe(['VISA', null])
        ->and(Schema::hasColumns('payments', ['provider_name']))->toBeFalse()
        ->and(Schema::hasTable('tender_options'))->toBeFalse()
        ->and(Schema::hasTable('tender_option_outlets'))->toBeFalse();

    // Up: each payment's name is the provider it stored, each Tenant with an outlet has the defaults, and every
    // outlet's catalogue changes.
    $migration->up();
    expect($stored())->toEqual($synced)
        ->and($changed())->toEqual($feed)
        ->and(OrderDocument::toArray(OrderDocument::fromArray($stored())))->toEqual($synced)
        ->and($payments())->toBe([
            ['tender' => 'card', 'provider' => 'VISA', 'provider_name' => 'VISA'],
            ['tender' => 'duitnow', 'provider' => null, 'provider_name' => null],
        ])
        ->and($options(3))->toEqual($defaults)
        ->and($options(4))->toEqual($defaults)
        ->and(array_column($defaults, 'code'))->toBe(['visa', 'mastercard', 'mydebit', 'amex', 'tng_ewallet', 'grabpay', 'boost', 'shopeepay', 'maybank_qr'])
        ->and($revision())->toBe($before + 1)
        ->and(Schema::hasColumns('tender_option_outlets', ['tenant_id', 'outlet_id', 'tender_option_id', 'offered', 'updated_at']))->toBeTrue();
});

test('migration 000019 takes the supplier\'s books and the declined requests back on the way down, and starts each e-invoicing supplier on its creation day', function () {
    fakeMyInvois();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'Asia/Kuala_Lumpur'));
    $this->outlet = outlet();
    [$this->device, $this->token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
    $this->supplier = supplier($this->outlet);
    $invoiced = saleOn('2026-11-20', 1, buyer: buyer());
    $consolidated = saleOn('2026-11-20', 2);
    saleOn('2026-11-20', 3, price: 1_000_000);
    closeBusinessDay($this->token, '2026-11-20', $this->farid->id, ['reason' => 'Drawer counted tomorrow'])->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 00:20:00', 'Asia/Kuala_Lumpur'));
    consolidate();
    sendCommands($this->token, [taxInvoiceRequested(nextSequence(), $consolidated['order'], staffId: $this->farid->id)])->assertOk();
    $kinds = fn (): array => DB::table('tax_invoices')->orderBy('kind')->orderBy('status')->get(['kind', 'status'])->map(fn ($row) => "{$row->kind} {$row->status}")->all();
    expect($kinds())->toBe(['consolidated_invoice submitted', 'general_public_invoice submitted', 'invoice declined', 'invoice valid']);
    $migration = require database_path('migrations/2026_12_10_000019_consolidate_einvoices.php');

    // Down: the till's invoice alone; the declined request's feed record gone with it.
    $migration->down();
    expect($kinds())->toBe(['invoice valid'])
        ->and(DB::table('tax_invoices')->value('order_id'))->toBe($invoiced['order'])
        ->and(DB::table('changes')->where('record_type', 'tax_invoice')->whereRaw("document->>'status' = 'declined'")->count())->toBe(0)
        ->and(Schema::hasTable('consolidated_orders'))->toBeFalse()
        ->and(Schema::hasTable('consolidated_refunds'))->toBeFalse()
        ->and(Schema::hasColumns('tax_invoices', ['period_start']))->toBeFalse()
        ->and(Schema::hasColumns('suppliers', ['einvoicing_from']))->toBeFalse();

    // Up: e-invoicing from the day the supplier was made (Malaysia), its tables and columns back.
    DB::table('suppliers')->update(['created_at' => CarbonImmutable::parse('2026-11-01 23:30:00', 'Asia/Kuala_Lumpur')->utc()]);
    $migration->up();
    expect(DB::table('suppliers')->value('einvoicing_from'))->toBe('2026-11-01')
        ->and(Schema::hasColumns('consolidated_orders', ['tax_invoice_id', 'tenant_id', 'order_id', 'released_at']))->toBeTrue()
        ->and(Schema::hasColumns('consolidated_refunds', ['tax_invoice_id', 'tenant_id', 'order_id', 'refund_id', 'released_at']))->toBeTrue()
        ->and(Schema::hasColumns('tax_invoices', ['period_start', 'period_end', 'reason', 'rejection_requested_at']))->toBeTrue();
});

it('keeps milliseconds in every time with a zone (B16)', function () {
    $columns = DB::table('information_schema.columns')
        ->where('table_schema', 'pos')
        ->where('data_type', 'timestamp with time zone')
        ->where('datetime_precision', '!=', 3)
        ->orderBy('table_name')->orderBy('column_name')
        ->get(['table_name', 'column_name'])
        ->map(fn ($column) => "{$column->table_name}.{$column->column_name}")
        ->all();

    expect($columns)->toBe([])
        ->and(DB::table('information_schema.columns')->where('table_schema', 'pos')->where('data_type', 'timestamp with time zone')->count())->toBeGreaterThan(100);
});

test('migration 000020 widens every time with a zone made before it, and narrows the same ones on the way down', function () {
    $connection = scratchDatabase();
    PrepareSchemas::prepare($connection);
    $migrations = glob(database_path('migrations/*.php'));
    $b16 = database_path('migrations/2026_12_10_000020_store_timestamps_as_instants.php');
    $precisions = fn (): array => $connection->table('information_schema.columns')
        ->where('table_schema', 'pos')->where('data_type', 'timestamp with time zone')
        ->selectRaw('datetime_precision, count(*) as columns')->groupBy('datetime_precision')->orderBy('datetime_precision')
        ->pluck('columns', 'datetime_precision')->all();

    // The tables as they were made before B16, when a timestampTz() had whole seconds.
    Builder::defaultTimePrecision(0);
    try {
        Artisan::call('migrate', ['--database' => 'scratch', '--realpath' => true, '--path' => array_values(array_diff($migrations, [$b16]))]);
    } finally {
        Builder::defaultTimePrecision(3);
    }
    $before = $precisions();
    expect($before[0])->toBe(73);

    // Up: every one keeps milliseconds. Down: the same 73 back to whole seconds.
    Artisan::call('migrate', ['--database' => 'scratch', '--realpath' => true, '--path' => [$b16]]);
    expect($precisions())->toBe([3 => array_sum($before)]);

    Artisan::call('migrate:rollback', ['--database' => 'scratch', '--realpath' => true, '--path' => [$b16]]);
    expect($precisions())->toBe($before);
});
