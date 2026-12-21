<?php

use App\Domain\Staff\Role;
use App\Models\Item;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Migration 000020 (B16): rows stored before B16 hold a device's time 8 hours late and without its milliseconds, when
 * the command being saved set it. The migration corrects each from its record's document or its command's envelope,
 * and a second run changes nothing.
 */

beforeEach(function () {
    // 12:31:05.120 in Kuala Lumpur.
    $this->travelTo(CarbonImmutable::parse('2026-12-10T04:31:05.120Z'));
    fakeBackOffice([FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp'])]);
    // The CDP unreachable: the events and the capture stay, as on a stack that has not sent them yet.
    $this->cdp = fakeCdp()->unreachable();
    $this->outlet = outlet();
    [$this->device, $this->token] = pairedDevice(counter($this->outlet));
    $this->aisyah = staffMember($this->outlet);
    $this->farid = staffMember($this->outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    openBusinessDay($this->outlet, $this->aisyah);
    $this->drawerId = openCashDrawer($this->device, $this->aisyah);
    importCatalog([
        'categories' => [['code' => 'SIDES', 'name' => 'Sides']],
        'items' => [['code' => 'SID-003', 'category' => 'SIDES', 'name' => 'Cheesy Potato Wedges', 'price' => 1180]],
    ]);
    $this->wedges = CurrentTenant::run(3, fn () => Item::query()->sole());
});

/**
 * Every column a device's time is written to, each row's in UTC to the millisecond, keyed `table.column` and the row.
 *
 * @return array<string, string|null>
 */
function deviceTimes(): array
{
    $columns = [
        'orders' => ['id', ['opened_at', 'held_at', 'closed_at', 'seated_at', 'bill_printed_at', 'changed_at']],
        'payments' => ['id', ['taken_at']],
        'refunds' => ['id', ['refunded_at']],
        'business_days' => ['id', ['opened_at', 'closed_at', 'changed_at']],
        'drawer_sessions' => ['id', ['opened_at', 'counted_at', 'changed_at']],
        'drawer_movements' => ['command_id', ['occurred_at']],
        'clock_entries' => ['id', ['clocked_in_at', 'clocked_out_at', 'changed_at']],
        'commands' => ['id', ['occurred_at']],
        'member_captures' => ['order_id', ['captured_at']],
        'cdp_outbox' => ['id', ['occurred_at']],
    ];
    $times = [];
    foreach ($columns as $table => [$key, $names]) {
        foreach (DB::table($table)->orderBy($key)->get([$key, ...array_map(fn (string $name) => DB::raw(
            "to_char({$name} at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.MS\"Z\"') as {$name}"
        ), $names)]) as $row) {
            foreach ($names as $name) {
                $times["{$table}.{$name} {$row->{$key}}"] = $row->{$name};
            }
        }
    }

    return $times;
}

/** The rows as HEAD stored them before B16: the saved command's times 8 hours late, every time to the second. */
function breakTimesAsBeforeB16(): void
{
    $late = fn (string $column) => "{$column} = date_trunc('second', {$column}) + interval '8 hours'";
    $whole = fn (string $column) => "{$column} = date_trunc('second', {$column})";
    DB::statement('UPDATE orders SET '.implode(', ', [$whole('opened_at'), $late('closed_at'), $late('changed_at')]));
    DB::statement('UPDATE payments SET '.$late('taken_at'));
    DB::statement('UPDATE refunds SET '.$late('refunded_at'));
    DB::statement('UPDATE business_days SET '.implode(', ', [$whole('opened_at'), $late('changed_at')]));
    DB::statement('UPDATE drawer_sessions SET '.implode(', ', [$whole('opened_at'), $late('changed_at')]));
    DB::statement('UPDATE drawer_movements SET '.$late('occurred_at'));
    DB::statement('UPDATE clock_entries SET '.implode(', ', [$late('clocked_in_at'), $late('changed_at')]));
    DB::statement('UPDATE commands SET '.$whole('occurred_at'));
    DB::statement('UPDATE member_captures SET '.$late('captured_at'));
    DB::statement('UPDATE cdp_outbox SET '.$late('occurred_at'));
}

function storeTimestampsMigration(): object
{
    return require database_path('migrations/2026_12_10_000020_store_timestamps_as_instants.php');
}

test('migration 000020 corrects every device time from its document or envelope, and a second run changes nothing', function () {
    // A card sale with a member captured; a wedge refunded a minute later; a clock-in and a float added; a command
    // whose time could not be read.
    $orderId = (string) Str::uuid7();
    $line = soldLine($this->wedges, 2);
    $bill = takeawayBill(2360);
    $sequence = nextSequence();
    $payment = paymentTaken($sequence + 3, $orderId, 'card', $bill['total']);
    sendCommands($this->token, [
        ...openWith($sequence, $orderId, [$line]),
        memberCaptured($sequence + 2, $orderId),
        $payment,
        envelope($sequence + 4, 'OrderCompleted', ['order_id' => $orderId, 'bill' => $bill, 'receipt_token' => receiptToken()]),
    ])->assertOk()->assertJsonPath('results.*.status', array_fill(0, 5, 'accepted'));
    $this->travel(61_250)->milliseconds();
    refundWedge(['order' => $orderId, 'line' => $line['line_id'], 'payment' => $payment['payload']['payment_id']]);
    sendCommands($this->token, [
        envelope(nextSequence(), 'StaffClockedIn', ['clock_entry_id' => (string) Str::uuid7()]),
        envelope(nextSequence() + 1, 'FloatAdded', ['drawer_session_id' => $this->drawerId, 'amount' => 5000, 'reason' => 'Short of small notes']),
        [...envelope(nextSequence() + 2, 'StaffClockedIn', ['clock_entry_id' => (string) Str::uuid7()]), 'occurred_at' => 'half past noon'],
    ])->assertOk()->assertJsonPath('results.*.status', ['accepted', 'accepted', 'rejected']);

    $right = deviceTimes();
    $order = DB::table('orders')->where('id', $orderId)->first();
    $document = json_decode($order->document, true, flags: JSON_THROW_ON_ERROR);
    expect($right["orders.closed_at {$orderId}"])->toBe($document['closed_at'])->toBe('2026-12-10T04:31:05.120Z')
        ->and($right["refunds.refunded_at {$document['refunds'][0]['id']}"])->toBe($document['refunds'][0]['refunded_at'])->toBe('2026-12-10T04:32:06.370Z')
        // Every time is one the device sent: the day and drawer opened two hours before (the helpers), the sale, the
        // refund.
        ->and(array_values(array_unique(array_filter($right))))->toEqualCanonicalizing(['2026-12-10T02:31:05.120Z', '2026-12-10T04:31:05.120Z', '2026-12-10T04:32:06.370Z'])
        ->and(DB::table('cdp_outbox')->pluck('event_type')->sort()->values()->all())->toBe(['OrderCompleted', 'OrderRefunded'])
        ->and(DB::table('member_captures')->count())->toBe(1)
        ->and(DB::table('commands')->whereNull('occurred_at')->count())->toBe(1);

    // A document from before B9 has no seated_at: its column is left as it is.
    DB::statement("UPDATE orders SET document = document - 'seated_at', seated_at = '2026-12-01T00:00:00.250Z'");
    $right["orders.seated_at {$orderId}"] = '2026-12-01T00:00:00.250Z';
    breakTimesAsBeforeB16();
    $broken = deviceTimes();
    $columnsBroken = array_values(array_unique(array_map(fn (string $key) => strtok($key, ' '), array_keys(array_diff_assoc($right, $broken)))));
    sort($columnsBroken);
    expect($columnsBroken)->toBe([
        'business_days.changed_at', 'business_days.opened_at', 'cdp_outbox.occurred_at', 'clock_entries.changed_at',
        'clock_entries.clocked_in_at', 'commands.occurred_at', 'drawer_movements.occurred_at', 'drawer_sessions.changed_at',
        'drawer_sessions.opened_at', 'member_captures.captured_at', 'orders.changed_at', 'orders.closed_at',
        'orders.opened_at', 'payments.taken_at', 'refunds.refunded_at',
    ]);

    storeTimestampsMigration()->up();
    expect(deviceTimes())->toBe($right);

    storeTimestampsMigration()->up();
    expect(deviceTimes())->toBe($right);
});
