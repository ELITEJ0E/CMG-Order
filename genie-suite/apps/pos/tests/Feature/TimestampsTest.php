<?php

use App\Domain\Staff\Role;
use App\Models\ClockEntry;
use App\Models\Item;
use App\Models\Order;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Timestamps as stored (B16): a device sends its local time with its offset (`+08:00` in Kuala Lumpur) and
 * milliseconds; every timestamp column holds the same instant, to the millisecond, whichever zone it came in.
 */

beforeEach(function () {
    // 12:31:05.120 in Kuala Lumpur: the envelopes' `occurred_at` is `2026-12-10T12:31:05.120+08:00`.
    $this->travelTo(CarbonImmutable::parse('2026-12-10T04:31:05.120Z'));
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos'])]);
    $this->outlet = outlet();
    $this->counter = counter($this->outlet);
    [$this->device, $this->token] = pairedDevice($this->counter);
    $this->aisyah = staffMember($this->outlet);
    openBusinessDay($this->outlet, $this->aisyah);
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
});

/** The column as Postgres holds it, in UTC to the millisecond. */
function storedUtc(string $table, string $column, string $key, string $id): ?string
{
    return DB::table($table)->where($key, $id)->value(DB::raw("to_char({$column} at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.MS\"Z\"')"));
}

/** A cash takeaway of one wedge (RM11.80, SST RM0.71: RM12.51, rounded to RM12.50), completed. */
function syncedCashSale(string $orderId): void
{
    $sequence = nextSequence();
    sendCommands(test()->token, [
        ...openWith($sequence, $orderId, [soldLine(test()->wedges)]),
        paymentTaken($sequence + 2, $orderId, 'cash', 1251, -1, 1300),
        envelope($sequence + 3, 'OrderCompleted', ['order_id' => $orderId, 'bill' => takeawayBill(1180), 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'accepted', 'accepted']);
}

test('an order synced with a +08:00 time is stored as the same instant', function () {
    $orderId = (string) Str::uuid7();
    syncedCashSale($orderId);

    // To the second here; the milliseconds are the next test's.
    $stored = fn (string $table, string $column, string $key) => substr((string) storedUtc($table, $column, $key, $orderId), 0, 19);
    expect([
        'orders.opened_at' => $stored('orders', 'opened_at', 'id'),
        'orders.closed_at' => $stored('orders', 'closed_at', 'id'),
        'orders.changed_at' => $stored('orders', 'changed_at', 'id'),
        'payments.taken_at' => $stored('payments', 'taken_at', 'order_id'),
    ])->toBe(array_fill_keys(['orders.opened_at', 'orders.closed_at', 'orders.changed_at', 'payments.taken_at'], '2026-12-10T04:31:05'));

    // The document has always written UTC; the column must agree with it.
    $order = CurrentTenant::run(3, fn () => Order::query()->findOrFail($orderId));
    expect($order->document['closed_at'])->toBe('2026-12-10T04:31:05.120Z')
        ->and($order->closed_at->equalTo(CarbonImmutable::parse($order->document['closed_at'])))->toBeTrue();
});

test('a clock entry synced with a +08:00 time is stored as the same instant', function () {
    $entryId = (string) Str::uuid7();
    sendCommands($this->token, [envelope(nextSequence(), 'StaffClockedIn', ['clock_entry_id' => $entryId])])
        ->assertOk()->assertJsonPath('results.0.status', 'accepted');

    $entry = CurrentTenant::run(3, fn () => ClockEntry::query()->findOrFail($entryId));
    expect(substr((string) storedUtc('clock_entries', 'clocked_in_at', 'id', $entryId), 0, 19))->toBe('2026-12-10T04:31:05')
        ->and($entry->clocked_in_at->equalTo(CarbonImmutable::parse('2026-12-10T04:31:05.120Z')))->toBeTrue();
});

test('a millisecond timestamp keeps its milliseconds', function () {
    $orderId = (string) Str::uuid7();
    syncedCashSale($orderId);

    // occurred_at: the device's time, already converted to UTC by B8's fix; received_at: the server's now().
    $commandId = (string) DB::table('commands')->where('order_id', $orderId)->orderBy('sequence')->value('id');
    expect([
        'commands.occurred_at' => storedUtc('commands', 'occurred_at', 'id', $commandId),
        'commands.received_at' => storedUtc('commands', 'received_at', 'id', $commandId),
        'orders.opened_at' => storedUtc('orders', 'opened_at', 'id', $orderId),
        'orders.closed_at' => storedUtc('orders', 'closed_at', 'id', $orderId),
    ])->toBe(array_fill_keys(['commands.occurred_at', 'commands.received_at', 'orders.opened_at', 'orders.closed_at'], '2026-12-10T04:31:05.120Z'));
});

test('a drawer movement synced with a +08:00 time is stored as the same instant, to the millisecond', function () {
    sendCommands($this->token, [envelope(nextSequence(), 'FloatAdded', ['drawer_session_id' => $this->drawerId, 'amount' => 5000, 'reason' => 'Short of small notes'])])
        ->assertOk()->assertJsonPath('results.0.status', 'accepted');

    // Movements go in with the query builder's insert(), not Eloquent. The float added is the newest; the opening
    // float is the helper's, two hours before.
    $movement = (string) DB::table('drawer_movements')->where('drawer_session_id', $this->drawerId)->orderByDesc('position')->value('command_id');
    expect([
        'drawer_movements.occurred_at' => storedUtc('drawer_movements', 'occurred_at', 'command_id', $movement),
        'drawer_sessions.changed_at' => storedUtc('drawer_sessions', 'changed_at', 'id', $this->drawerId),
    ])->toBe(array_fill_keys(['drawer_movements.occurred_at', 'drawer_sessions.changed_at'], '2026-12-10T04:31:05.120Z'));
});

test('a business day opened with a +08:00 time is stored as the same instant', function () {
    $farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    sendCommands($this->token, [envelope(nextSequence(), 'BusinessDayOpened', ['business_date' => '2026-12-11'], staffId: $farid->id)])
        ->assertOk()->assertJsonPath('results.0.status', 'accepted');

    expect(storedUtc('business_days', 'opened_at', 'business_date', '2026-12-11'))->toBe('2026-12-10T04:31:05.120Z');
});

test('a time bound in a query is compared as the instant, to the millisecond', function () {
    syncedCashSale((string) Str::uuid7());

    $closedFrom = fn (string $time) => CurrentTenant::run(3, fn () => Order::query()
        ->where('closed_at', '>=', CarbonImmutable::parse($time, 'Asia/Kuala_Lumpur'))->exists());
    expect($closedFrom('2026-12-10 12:31:05.120'))->toBeTrue()
        ->and($closedFrom('2026-12-10 12:31:05.121'))->toBeFalse();
});
