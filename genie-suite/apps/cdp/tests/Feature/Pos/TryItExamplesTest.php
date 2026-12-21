<?php

use App\Customer\Orders\PosOrder;
use App\Customer\Pos\Http\DocumentPosEvents;
use App\Customer\Pos\Producer;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| The API docs pages' Try it examples (DocumentPosEvents): each batch, sent as it is, is processed into the orders it
| describes, and its bills add up.
*/

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

/**
 * @return list<array<string, mixed>> the example's events
 */
function tryItExample(Producer $producer, string $name): array
{
    return (new DocumentPosEvents($producer))->examples()[$name]['events'];
}

function sendTryIt(Producer $producer, array $events): void
{
    $producer === Producer::MiniProgram ? deliverFromMiniProgram(...$events) : deliver(...$events);
}

function triedOrder(string $posOrderId): PosOrder
{
    return CurrentTenant::run(3, fn (): PosOrder => PosOrder::query()->with('payments')->where('pos_order_id', $posOrderId)->sole());
}

test('each completed order\'s bill adds up: lines, totals and payments', function (Producer $producer, string $name) {
    foreach (tryItExample($producer, $name) as $event) {
        $data = $event['data'];
        $totals = $data['totals'];

        expect(array_sum(array_column($data['lines'], 'net')))->toBe($totals['gross'] - $totals['promotion_discount'] - $totals['voucher_discount'])
            ->and($totals['gross'] - $totals['promotion_discount'] - $totals['voucher_discount'] + $totals['service_charge'] + $totals['tax'])->toBe($totals['collected'])
            ->and(array_sum(array_column($data['payments'], 'amount')))->toBe($totals['collected']);
    }
})->with([Producer::GeniePos, Producer::MiniProgram])->with(['OrderCompleted', 'DiscountVoucher']);

test('a completed order example is stored as its bill, with its payments', function (Producer $producer, string $name) {
    $events = tryItExample($producer, $name);

    sendTryIt($producer, $events);

    foreach ($events as $event) {
        $data = $event['data'];
        $order = triedOrder($data['pos_order_id']);

        expect($order->only(['gross', 'voucher_discount', 'service_charge', 'tax', 'collected', 'channel']))->toBe([
            'gross' => $data['totals']['gross'],
            'voucher_discount' => $data['totals']['voucher_discount'],
            'service_charge' => $data['totals']['service_charge'],
            'tax' => $data['totals']['tax'],
            'collected' => $data['totals']['collected'],
            'channel' => $data['channel'],
        ])->and($order->member_id)->toBeNull()
            ->and($order->payments->map(fn ($payment): array => [$payment->method->value, $payment->provider, $payment->amount])->all())
            ->toBe(array_map(fn (array $payment): array => [$payment['method'], $payment['provider'], $payment['amount']], $data['payments']));
    }
})->with([Producer::GeniePos, Producer::MiniProgram])->with(['OrderCompleted', 'DiscountVoucher']);

test('a discount voucher comes off the bill before tax', function () {
    sendTryIt(Producer::GeniePos, tryItExample(Producer::GeniePos, 'DiscountVoucher'));

    expect(triedOrder('ORD-20261020-0042')->only(['voucher_discount', 'tax', 'collected']))->toBe(['voucher_discount' => 500, 'tax' => 207, 'collected' => 3650]);
});

test('the void and refund examples apply to the first example\'s order', function (Producer $producer) {
    sendTryIt($producer, tryItExample($producer, 'OrderCompleted'));
    $orderId = tryItExample($producer, 'OrderCompleted')[0]['data']['pos_order_id'];

    sendTryIt($producer, tryItExample($producer, 'OrderRefunded'));
    expect(triedOrder($orderId)->refunded)->toBe(1474);

    sendTryIt($producer, tryItExample($producer, 'OrderVoided'));
    expect(triedOrder($orderId)->voided_at)->not->toBeNull();
})->with([Producer::GeniePos, Producer::MiniProgram]);
