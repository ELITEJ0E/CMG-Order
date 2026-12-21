<?php

use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Pos\PosEventStatus;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;

beforeEach(function () {
    fakeGeniePos();
    enableLoyalty();
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

test('a completed mini program order is a POS Order on which its Member earns, and a void takes the points back', function () {
    $order = miniProgramOrder(['member' => ['member_id' => $this->member->id], 'totals' => ['gross' => 2320, 'collected' => 2320, 'currency' => 'MYR']]);
    $id = $order['data']['pos_order_id'];

    deliverFromMiniProgram($order);

    expect(CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', $id)->sole()->only('member_id', 'channel', 'order_type', 'collected')))
        ->toBe(['member_id' => $this->member->id, 'channel' => 'mini_program', 'order_type' => 'pickup', 'collected' => 2320])
        ->and(ledger($this->member))->toBe([['earn', 23, 23, $id]]);

    deliverFromMiniProgram(posEvent('OrderVoided', ['pos_order_id' => $id, 'order_version' => 2], ['producer' => 'genie-mini-program']));

    expect(collect(ledger($this->member))->sum(1))->toBe(0);
});

test('the consumer API takes only the mini program\'s own orders', function (array $data, array $overrides, string $code, ?string $field) {
    $result = consumerPost('events', ['events' => [miniProgramOrder($data, $overrides)]])->assertStatus(202)->json('results.0');

    expect($result)->toMatchArray(['status' => 'rejected', 'code' => $code]);

    if ($field !== null) {
        expect($result['errors'])->toHaveKey($field);
    }

    expect(CurrentTenant::run(3, fn () => PosOrder::query()->count()))->toBe(0);
})->with([
    'from Genie POS' => [[], ['producer' => 'genie-pos'], 'producer_mismatch', null],
    'from the till' => [['channel' => 'pos'], [], 'schema_invalid', '/data/channel'],
    'an order ID that is not a UUID' => [['pos_order_id' => 'ORD-9'], [], 'schema_invalid', '/data/pos_order_id'],
    'a Member by phone' => [['member' => ['phone' => '+60123456789']], [], 'schema_invalid', '/data/member'],
]);

test('Genie POS cannot report a mini program order', function (array $data, array $overrides, string $code) {
    posPost('events', ['events' => [orderCompleted($data, $overrides)]])->assertStatus(202)
        ->assertJsonPath('results.0.status', 'rejected')
        ->assertJsonPath('results.0.code', $code);
})->with([
    'as the mini program' => [[], ['producer' => 'genie-mini-program'], 'producer_mismatch'],
    'with its channel' => [['channel' => 'mini_program'], [], 'schema_invalid'],
]);

test('an event about an order the other producer reported fails, and is not retried', function () {
    $id = (string) Str::uuid();
    deliver(orderCompleted(['pos_order_id' => $id]));

    deliverFromMiniProgram($fromMiniProgram = miniProgramOrder(['pos_order_id' => $id, 'order_version' => 2]));
    deliverFromMiniProgram($voidFromMiniProgram = posEvent('OrderVoided', ['pos_order_id' => $id, 'order_version' => 3], ['producer' => 'genie-mini-program']));

    expect(storedEvent($fromMiniProgram)->only('status', 'failure'))->toBe(['status' => PosEventStatus::Failed, 'failure' => 'order_not_for_producer'])
        ->and(storedEvent($voidFromMiniProgram)->only('status', 'failure'))->toBe(['status' => PosEventStatus::Failed, 'failure' => 'order_not_for_producer'])
        ->and(CurrentTenant::run(3, fn () => PosOrder::query()->sole()->only('channel', 'order_version', 'voided_at')))->toBe(['channel' => 'pos', 'order_version' => 1, 'voided_at' => null]);

    $theMiniProgramsOwn = miniProgramOrder();
    deliverFromMiniProgram($theMiniProgramsOwn);
    deliver($refund = posEvent('OrderRefunded', ['pos_order_id' => $theMiniProgramsOwn['data']['pos_order_id'], 'order_version' => 2, 'lines' => [], 'refund_total' => 100]));

    expect(storedEvent($refund)->only('status', 'failure'))->toBe(['status' => PosEventStatus::Failed, 'failure' => 'order_not_for_producer']);
});
