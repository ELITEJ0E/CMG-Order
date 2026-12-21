<?php

use App\Customer\Orders\PosOrder;
use App\Customer\Pos\PosEventStatus;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/*
| A completion or void that arrives when its order already has its `order_version` or a newer one changes nothing, and
| says so: it is superseded, with the version that superseded it.
*/

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

function voidedAt(): ?CarbonInterface
{
    return CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', 'ORD-1')->sole()->voided_at);
}

/** @return array{status: PosEventStatus, superseded_by_version: int|null} */
function outcome(array $event): array
{
    return storedEvent($event)->only(['status', 'superseded_by_version']);
}

test('an order completed again at the version it was voided over is superseded by the void, and stays voided', function () {
    deliver($completed = orderCompleted(['order_version' => 3]));
    deliver($void = posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 4]));
    deliver($again = orderCompleted(['order_version' => 3]));

    expect(outcome($completed))->toBe(['status' => PosEventStatus::Processed, 'superseded_by_version' => null])
        ->and(outcome($void))->toBe(['status' => PosEventStatus::Processed, 'superseded_by_version' => null])
        ->and(outcome($again))->toBe(['status' => PosEventStatus::Superseded, 'superseded_by_version' => 4])
        ->and(voidedAt())->not->toBeNull();

    deliver($newer = orderCompleted(['order_version' => 5]));

    expect(outcome($newer)['status'])->toBe(PosEventStatus::Processed)
        ->and(voidedAt())->toBeNull();
});

test('a void at the order\'s own version is superseded, and leaves the order completed', function () {
    deliver(orderCompleted(['order_version' => 2]));
    deliver($void = posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]));

    expect(outcome($void))->toBe(['status' => PosEventStatus::Superseded, 'superseded_by_version' => 2])
        ->and(voidedAt())->toBeNull();
});

test('a refund is never superseded: it counts whatever version it carries', function () {
    deliver(orderCompleted(['order_version' => 2]));
    deliver($refund = posEvent('OrderRefunded', [
        'pos_order_id' => 'ORD-1',
        'order_version' => 1,
        'lines' => [['line_id' => 'L1', 'qty' => 1, 'amount' => 500]],
        'refund_total' => 500,
    ]));

    expect(outcome($refund))->toBe(['status' => PosEventStatus::Processed, 'superseded_by_version' => null]);
});

test('the migration marks the events processed before it that were superseded, as processing now does', function () {
    $this->travelTo('2026-11-11T03:00:00Z');
    $sent = [];
    foreach ([
        orderCompleted(['order_version' => 3]),
        posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 4]),
        orderCompleted(['order_version' => 3]),
        posEvent('OrderVoided', ['pos_order_id' => 'ORD-1', 'order_version' => 2]),
        posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 1, 'lines' => [['line_id' => 'L1', 'qty' => 1, 'amount' => 500]], 'refund_total' => 500]),
        orderCompleted(['order_version' => 5]),
        orderCompleted(['pos_order_id' => 'ORD-2', 'order_version' => 1]),
    ] as $event) {
        deliver($sent[] = $event);
        $this->travel(1)->seconds();
    }
    $outcomes = fn (): array => array_map(outcome(...), $sent);
    $processed = $outcomes();

    // As the events stood before the migration: every one processed.
    DB::connection('customer')->table('pos_events')->update(['status' => 'processed', 'superseded_by_version' => null]);

    $migration = require database_path('migrations/customer/2026_11_12_000001_add_superseded_to_pos_events.php');
    (fn () => $this->fillSuperseded())->call($migration);

    expect($outcomes())->toEqual($processed)
        ->and(array_column($processed, 'status'))->toBe([
            PosEventStatus::Processed, PosEventStatus::Processed, PosEventStatus::Superseded, PosEventStatus::Superseded,
            PosEventStatus::Processed, PosEventStatus::Processed, PosEventStatus::Processed,
        ]);
});

test('the migration leaves an event processed in the same second as the version that beat it', function () {
    $this->travelTo('2026-11-11T03:00:00Z');
    deliver(orderCompleted(['order_version' => 2]));
    deliver($older = orderCompleted(['order_version' => 1]));
    DB::connection('customer')->table('pos_events')->update(['status' => 'processed', 'superseded_by_version' => null]);

    $migration = require database_path('migrations/customer/2026_11_12_000001_add_superseded_to_pos_events.php');
    (fn () => $this->fillSuperseded())->call($migration);

    expect(outcome($older)['status'])->toBe(PosEventStatus::Processed);
});
