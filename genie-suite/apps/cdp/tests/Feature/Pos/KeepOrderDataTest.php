<?php

use App\Customer\Loyalty\PointLot;
use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderRefund;
use App\Customer\Pos\PosEvent;
use App\Customer\Pos\PosEventStatus;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/*
| Slice 12d: the CDP throws away no order data (D11, D15).
*/

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
});

function keptOrder(string $posOrderId = 'ORD-1'): PosOrder
{
    return CurrentTenant::run(3, fn () => PosOrder::query()->with(['lines', 'refunds.lines'])->where('pos_order_id', $posOrderId)->firstOrFail());
}

/**
 * @return array<string, mixed> the payload as the database holds it
 */
function storedPayload(array $event): array
{
    return json_decode((string) DB::connection('customer')->table('pos_events')->where('event_id', $event['event_id'])->value('payload'), true);
}

/**
 * @param  list<array{line_id: string, qty: int, amount: int}>  $lines
 * @return array<string, mixed>
 */
function orderRefund(int $total, array $lines, int $version = 2, string $occurredAt = '2026-10-20T06:00:00Z'): array
{
    return posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => $version, 'lines' => $lines, 'refund_total' => $total], ['occurred_at' => $occurredAt]);
}

/** @return array<string, mixed> */
function twoLineOrder(array $data = []): array
{
    return orderCompleted([
        'lines' => [
            ['line_id' => 'L1', 'item_id' => 'ITM-1', 'category_id' => 'CAT-1', 'combo_id' => 'CMB-1', 'qty' => 2, 'unit_price' => 1500, 'promotion_discount' => 200, 'voucher_discount' => 0, 'net' => 2800],
            ['line_id' => 'L2', 'item_id' => 'ITM-2', 'category_id' => null, 'combo_id' => null, 'qty' => 1, 'unit_price' => 560, 'net' => 560],
        ],
        'totals' => ['gross' => 3560, 'promotion_discount' => 200, 'voucher_discount' => 0, 'service_charge' => 336, 'tax' => 222, 'collected' => 3918, 'currency' => 'MYR'],
        ...$data,
    ]);
}

test('an order keeps its lines, service charge, tax and item count', function () {
    deliver(twoLineOrder());

    $order = keptOrder();

    expect($order->only(['items', 'gross', 'promotion_discount', 'service_charge', 'tax', 'collected']))
        ->toBe(['items' => 3, 'gross' => 3560, 'promotion_discount' => 200, 'service_charge' => 336, 'tax' => 222, 'collected' => 3918])
        ->and($order->lines->map->only(['position', 'line_id', 'item_id', 'category_id', 'combo_id', 'qty', 'unit_price', 'promotion_discount', 'voucher_discount', 'net'])->all())
        ->toBe([
            ['position' => 1, 'line_id' => 'L1', 'item_id' => 'ITM-1', 'category_id' => 'CAT-1', 'combo_id' => 'CMB-1', 'qty' => 2, 'unit_price' => 1500, 'promotion_discount' => 200, 'voucher_discount' => 0, 'net' => 2800],
            ['position' => 2, 'line_id' => 'L2', 'item_id' => 'ITM-2', 'category_id' => null, 'combo_id' => null, 'qty' => 1, 'unit_price' => 560, 'promotion_discount' => 0, 'voucher_discount' => 0, 'net' => 560],
        ]);
});

test('an order without service charge or tax keeps them as not sent', function () {
    deliver(orderCompleted());

    expect(keptOrder()->only(['service_charge', 'tax', 'items']))->toBe(['service_charge' => null, 'tax' => null, 'items' => 2]);
});

test('a newer version replaces the lines, and the earlier version stays in its event', function () {
    deliver($first = twoLineOrder());
    deliver(orderCompleted(['order_version' => 2]));

    // Each line names the version it came with, so the warehouse keeps only the current version's (A4).
    expect(keptOrder()->lines->pluck('item_id')->all())->toBe(['ITM-88'])
        ->and(keptOrder()->lines->pluck('order_version')->all())->toBe([2])
        ->and(keptOrder()->items)->toBe(2)
        ->and(array_column(storedPayload($first)['data']['lines'], 'item_id'))->toBe(['ITM-1', 'ITM-2']);

    // An older version arriving late changes nothing.
    deliver(twoLineOrder(['order_version' => 1]));

    expect(keptOrder()->lines->pluck('item_id')->all())->toBe(['ITM-88']);
});

test('each refund is kept with its lines, and counts for no more than is left of what was collected', function () {
    deliver(twoLineOrder());
    deliver($first = orderRefund(560, [['line_id' => 'L2', 'qty' => 1, 'amount' => 560]]));
    deliver(orderRefund(5000, [['line_id' => 'L1', 'qty' => 2, 'amount' => 5000]], version: 3, occurredAt: '2026-10-21T01:00:00Z'));

    $order = keptOrder();

    expect($order->refunded)->toBe(3918)
        ->and($order->refunds->map->only(['event_id', 'order_version', 'refund_total', 'counted'])->all())->toBe([
            ['event_id' => $first['event_id'], 'order_version' => 2, 'refund_total' => 560, 'counted' => 560],
            ['event_id' => $order->refunds[1]->event_id, 'order_version' => 3, 'refund_total' => 5000, 'counted' => 3358],
        ])
        ->and($order->refunds[0]->refunded_at->toIso8601ZuluString())->toBe('2026-10-20T06:00:00Z')
        ->and($order->refunds->map(fn (PosOrderRefund $refund) => $refund->lines->map->only(['line_id', 'qty', 'amount'])->all())->all())->toBe([
            [['line_id' => 'L2', 'qty' => 1, 'amount' => 560]],
            [['line_id' => 'L1', 'qty' => 2, 'amount' => 5000]],
        ]);
});

test('a field beyond the contract stays in the event exactly as sent', function () {
    deliver($event = twoLineOrder(['table_no' => 'T7', 'kitchen' => ['notes' => [], 'flags' => new stdClass]]));

    expect(storedPayload($event)['data'])->toMatchArray(['table_no' => 'T7'])
        ->and(DB::connection('customer')->table('pos_events')->where('event_id', $event['event_id'])->value('payload'))
        ->toContain('"kitchen": {"flags": {}, "notes": []}');
});

test('an offline capture\'s phone, name and email leave the event once processed; the Member it reached takes their place', function () {
    deliver($event = capturedOrder());

    $member = CurrentTenant::run(3, fn () => Member::query()->sole());
    $data = storedPayload($event)['data'];

    expect($data['member'])->toBe(['member_id' => $member->id])
        ->and($data['captured_offline'])->toBeTrue()
        ->and($data['lines'])->toEqual($event['data']['lines'])
        ->and(json_encode(storedPayload($event)))->not->toContain('60123456789')->not->toContain('Aina')->not->toContain('aina@');
});

test('a capture that reached no Member, a Walk-in or a superseded version, is left with none', function () {
    deliver($walkIn = capturedOrder(['phone' => '12']));
    deliver(orderCompleted(['pos_order_id' => 'ORD-2', 'order_version' => 2]));
    deliver($stale = capturedOrder([], ['pos_order_id' => 'ORD-2']));

    expect(storedPayload($walkIn)['data']['member'])->toBeNull()
        ->and(storedPayload($stale)['data']['member'])->toBeNull()
        ->and(CurrentTenant::run(3, fn () => Member::query()->count()))->toBe(0);
});

test('a failed capture keeps the customer\'s details, so a retry can still sign them up', function () {
    posPost('events', ['events' => [$event = capturedOrder([], ['reservations' => ['not-a-reservation']])]])->assertStatus(202);

    expect(CurrentTenant::run(3, fn () => PosEvent::query()->sole()->status))->toBe(PosEventStatus::Failed)
        ->and(storedPayload($event)['data']['member']['phone'])->toBe('+60123456789');
});

test('an order keeps what it earned and spent in points, the tier it earned at, and when its points expire', function () {
    enableLoyalty();
    $member = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($member, 20000));

    expect(keptOrder()->only(['points_earned', 'points_spent', 'tier']))->toBe(['points_earned' => 200, 'points_spent' => 0, 'tier' => 'BRONZE'])
        ->and(keptOrder()->points_expire_on->toDateString())->toBe(CurrentTenant::run(3, fn () => PointLot::query()->value('expires_on')->toDateString()));

    $reservation = holdPoints($member, 100, 'ORD-2');
    deliver(paid($member, 4500, ['pos_order_id' => 'ORD-2', 'reservations' => [$reservation]]));

    expect(keptOrder('ORD-2')->only(['points_earned', 'points_spent']))->toBe(['points_earned' => 45, 'points_spent' => 100]);

    deliver(posEvent('OrderRefunded', ['pos_order_id' => 'ORD-1', 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 5000]], 'refund_total' => 5000]));
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-2', 'order_version' => 2]));

    expect(keptOrder()->points_earned)->toBe(150)
        ->and(keptOrder('ORD-2')->only(['points_earned', 'points_spent']))->toBe(['points_earned' => 0, 'points_spent' => 0])
        ->and(keptOrder('ORD-2')->points_expire_on)->toBeNull()
        // The tier it was placed at stays, though a void took its points back.
        ->and(keptOrder('ORD-2')->tier)->toBe('BRONZE');
});

test('another Member on a newer version takes the order\'s tier with its points; a Walk-in\'s has none', function () {
    enableLoyalty();
    [$first, $second] = Member::factory()->count(2)->create(['tenant_id' => 3]);
    deliver(paid($first, 60000));
    deliver(paid($first, 1000, ['pos_order_id' => 'ORD-2']));

    expect(keptOrder('ORD-2')->tier)->toBe('SILVER');

    deliver(paid($second, 1000, ['pos_order_id' => 'ORD-2', 'order_version' => 2]));

    expect(keptOrder('ORD-2')->only(['tier', 'points_earned']))->toBe(['tier' => 'BRONZE', 'points_earned' => 10]);

    deliver(orderCompleted(['pos_order_id' => 'ORD-2', 'order_version' => 3]));

    expect(keptOrder('ORD-2')->only(['tier', 'points_earned']))->toBe(['tier' => null, 'points_earned' => 0]);
});

test('the migration fills from the stored events what processing them stores', function () {
    enableLoyalty();
    $member = Member::factory()->create(['tenant_id' => 3]);
    deliver(twoLineOrder(['member' => ['member_id' => $member->id]]));
    deliver(orderRefund(560, [['line_id' => 'L2', 'qty' => 1, 'amount' => 560]]));
    deliver($capture = capturedOrder([], ['pos_order_id' => 'ORD-2']));
    deliver(paid($member, 3000, ['pos_order_id' => 'ORD-3']));
    deliver(posEvent('OrderVoided', ['pos_order_id' => 'ORD-3', 'order_version' => 2]));

    $columns = ['pos_order_id', 'items', 'service_charge', 'tax', 'refunded', 'points_earned', 'points_spent', 'tier', 'points_expire_on'];
    $snapshot = fn (): array => [
        'orders' => CurrentTenant::run(3, fn () => PosOrder::query()->orderBy('pos_order_id')->get($columns)->toArray()),
        'lines' => DB::connection('customer')->table('pos_order_lines')->orderBy('pos_order_id')->orderBy('position')->get(['pos_order_id', 'position', 'line_id', 'item_id', 'qty', 'net'])->all(),
        'refunds' => DB::connection('customer')->table('pos_order_refunds')->get(['event_id', 'refund_total', 'counted'])->all(),
        'refund_lines' => DB::connection('customer')->table('pos_order_refund_lines')->get(['line_id', 'qty', 'amount'])->all(),
        'capture' => storedPayload($capture)['data']['member'],
    ];
    $processed = $snapshot();

    // As the tables stood before the migration: no lines or refunds, and the capture's details in its event.
    $db = DB::connection('customer');
    $db->table('pos_order_refund_lines')->delete();
    $db->table('pos_order_refunds')->delete();
    $db->table('pos_order_lines')->delete();
    $db->getSchemaBuilder()->dropColumns('pos_order_lines', ['order_version']);
    $db->table('pos_orders')->update(['items' => null, 'service_charge' => null, 'tax' => null, 'points_earned' => 0, 'points_spent' => 0, 'tier' => null, 'points_expire_on' => null]);
    $db->update("update pos_events set payload = jsonb_set(payload, '{data,member}', ?::jsonb) where event_id = ?", [json_encode($capture['data']['member']), $capture['event_id']]);

    $migration = require database_path('migrations/customer/2026_11_09_000000_keep_order_data.php');
    (fn () => [$this->fillFromEvents(), $this->fillPoints(), $this->stripPersonalData()])->call($migration);
    // Then the later migrations that touch the same rows.
    (require database_path('migrations/customer/2026_11_25_000000_add_order_version_to_pos_order_lines.php'))->up();

    expect($snapshot())->toEqual($processed);
});

/**
 * An offline capture on order ORD-1, version 1, with these details of the customer and of the order.
 *
 * @param  array<string, mixed>  $member
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function capturedOrder(array $member = [], array $data = []): array
{
    return twoLineOrder(['captured_offline' => true, 'member' => [
        'phone' => '+60123456789',
        'first_name' => 'Aina',
        'email' => 'aina@example.my',
        'consent' => ['sms' => true, 'email' => true, 'whatsapp' => false],
        'asked_by' => ['pos_staff_id' => 'STF-4'],
        ...$member,
    ], ...$data]);
}
