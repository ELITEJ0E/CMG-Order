<?php

use App\Customer\Loyalty\MemberPoints;
use App\Customer\Members\Member;
use App\Customer\Vouchers\Voucher;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Bonus points Vouchers (CDP HITL 27, group D4): nothing off the bill, extra points on the order, or on some menu items
| of it, at the base rate times the multiplier less one, whatever the Member's tier. The CDP works them out when it
| settles the order, so refunds and voids take them back with the rest.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->travelTo('2026-10-27T04:00:00Z');
    enableLoyalty();
    $this->mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
});

/**
 * A bonus points Voucher, ×2 on the whole order unless said otherwise, a copy issued to the Member.
 *
 * @param  array<string, mixed>  $attributes
 */
function bonusVoucher(Member $member, array $attributes = []): Voucher
{
    $voucher = makeVoucher(['name' => 'Double points', 'kind' => 'bonus_points', 'discount_type' => null, 'amount' => null, 'points_multiplier' => 200, ...$attributes]);
    issueVoucher($voucher, $member);

    return $voucher;
}

/**
 * @param  array<string, mixed>  $body
 */
function bonusHold(Member $member, Voucher $voucher, string $orderId, array $body = []): TestResponse
{
    return appPost('vouchers/reservations', ['member_id' => $member->id, 'voucher_id' => $voucher->id, 'order_id' => $orderId, 'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 4500, ...$body]);
}

/**
 * Genie POS reports the app order completed, collecting the amount with these lines.
 *
 * @param  list<string>  $reservations
 * @param  list<array<string, mixed>>|null  $lines
 */
function bonusOrder(Member $member, string $orderId, array $reservations, int $collected = 4500, ?array $lines = null): void
{
    deliver(paid($member, $collected, [
        'pos_order_id' => $orderId,
        'channel' => 'app',
        'order_type' => 'pickup',
        'business_date' => '2026-10-27',
        'completed_at' => now()->toIso8601ZuluString(),
        'reservations' => $reservations,
        'lines' => $lines ?? [['line_id' => '1', 'item_id' => 'ITM-88', 'qty' => 1, 'unit_price' => $collected, 'net' => $collected]],
    ]));
}

test('a ×2 Voucher takes nothing off the bill and the order earns twice the base points, in one figure', function () {
    $voucher = bonusVoucher($this->mei);
    $order = (string) Str::uuid();

    appGet("members/{$this->mei->id}/vouchers", ['amount_due' => 4500])
        ->assertJsonPath('data.0.kind', 'bonus_points')
        ->assertJsonPath('data.0.points_multiplier', 200)
        ->assertJsonPath('data.0.discount_type', null)
        ->assertJsonPath('data.0.applicable', true)
        ->assertJsonPath('data.0.discount', 0);
    $hold = bonusHold($this->mei, $voucher, $order)->assertCreated()
        ->assertJsonPath('kind', 'bonus_points')
        ->assertJsonPath('discount', 0)
        ->json('reservation_id');

    bonusOrder($this->mei, $order, [$hold]);

    // RM45 at 1 point per RM1, and 45 more.
    expect(ledger($this->mei))->toBe([['earn', 90, 90, $order]]);
    appGet("members/{$this->mei->id}/vouchers")->assertJsonCount(0, 'data');
});

test('the bonus is flat: the base rate times the multiplier less one, never times the Member\'s tier', function () {
    CurrentTenant::run(3, fn () => MemberPoints::query()->create(['member_id' => $this->mei->id, 'balance' => 0, 'tier' => 'GOLD', 'tier_reached_on' => '2026-10-01', 'tier_review_on' => '2027-10-01']));
    $voucher = bonusVoucher($this->mei, ['points_multiplier' => 300]);
    $order = (string) Str::uuid();

    bonusOrder($this->mei, $order, [bonusHold($this->mei, $voucher, $order)->json('reservation_id')]);

    // Gold earns 45 × 1.5 = 67 (rounded down); ×3 adds 2 × 45 = 90 at the base rate, not 135.
    expect(ledger($this->mei))->toBe([['earn', 157, 157, $order]]);
});

test('on menu items, the bonus is on their lines\' share of what the order earns on; the hold needs no lines', function () {
    $voucher = bonusVoucher($this->mei, ['menu_item_ids' => ['ITM-88']]);
    $order = (string) Str::uuid();
    // Lines that show none of its items are not offered it.
    appGet("members/{$this->mei->id}/vouchers", ['lines' => [['line_id' => 'L1', 'item_id' => 'ITM-7', 'net' => 1500]]])->assertJsonPath('data.0.not_applicable_reason', 'no_eligible_items');
    $hold = bonusHold($this->mei, $voucher, $order)->assertCreated()->json('reservation_id');

    // RM49.50 collected, after 10% tax on RM30 of ITM-88 and RM15 of ITM-7.
    bonusOrder($this->mei, $order, [$hold], 4950, [
        ['line_id' => '1', 'item_id' => 'ITM-88', 'qty' => 2, 'unit_price' => 1500, 'net' => 3000],
        ['line_id' => '2', 'item_id' => 'ITM-7', 'qty' => 1, 'unit_price' => 1500, 'net' => 1500],
    ]);

    // 49 base points, and 33 for ITM-88's two thirds of RM49.50.
    expect(ledger($this->mei))->toBe([['earn', 82, 82, $order]]);
});

test('a refund takes back its share of the bonus with the rest, and a void all of it and gives the copy back', function () {
    $voucher = bonusVoucher($this->mei);
    $order = (string) Str::uuid();
    bonusOrder($this->mei, $order, [bonusHold($this->mei, $voucher, $order)->json('reservation_id')]);

    deliver(posEvent('OrderRefunded', ['pos_order_id' => $order, 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 2000]], 'refund_total' => 2000]));
    // RM25 left: 25 and 25.
    expect(ledger($this->mei))->toBe([['earn', 90, 90, $order], ['order_change', -40, 50, $order]]);

    deliver(posEvent('OrderVoided', ['pos_order_id' => $order, 'order_version' => 3]));
    expect(ledger($this->mei))->toBe([['earn', 90, 90, $order], ['order_change', -40, 50, $order], ['order_change', -50, 0, $order]]);
    appGet("members/{$this->mei->id}/vouchers")->assertJsonPath('data.0.voucher_id', $voucher->id);
});

test('only an order that earns points has a bonus: none is held while loyalty is off, or does not earn in the app', function (array $settings) {
    enableLoyalty($settings, '2026-10-27T03:00:00Z');
    $voucher = bonusVoucher($this->mei);

    bonusHold($this->mei, $voucher, (string) Str::uuid())->assertUnprocessable()
        ->assertJsonPath('code', 'voucher_not_applicable')
        ->assertJsonPath('reason', 'no_points_earned');
    appGet("members/{$this->mei->id}/vouchers")->assertJsonPath('data.0.applicable', false)
        ->assertJsonPath('data.0.not_applicable_reason', 'no_points_earned');
})->with([
    'loyalty off' => [['enabled' => false]],
    'not in the app' => [['earn_channels' => ['pos']]],
]);

test('a stackable bonus stays held beside a stackable discount; the order earns on what it collected', function () {
    $bonus = bonusVoucher($this->mei, ['stackable' => true]);
    $five = makeVoucher(['stackable' => true]);
    issueVoucher($five, $this->mei);
    $order = (string) Str::uuid();

    $holds = [
        bonusHold($this->mei, $five, $order)->assertJsonPath('discount', 500)->json('reservation_id'),
        bonusHold($this->mei, $bonus, $order)->assertJsonPath('discount', 0)->json('reservation_id'),
    ];
    bonusOrder($this->mei, $order, $holds, 4000);

    expect(ledger($this->mei))->toBe([['earn', 80, 80, $order]]);
});

test('a bonus on menu items held after a stacked discount that left them nothing is refused; on other items it holds (V13a)', function () {
    $free = makeVoucher(['name' => 'ITM-88 free', 'discount_type' => 'percent', 'amount' => null, 'percent' => 100, 'menu_item_ids' => ['ITM-88'], 'stackable' => true]);
    issueVoucher($free, $this->mei);
    $onFree = bonusVoucher($this->mei, ['name' => 'Double points on ITM-88', 'menu_item_ids' => ['ITM-88'], 'stackable' => true]);
    $onRest = bonusVoucher($this->mei, ['name' => 'Double points on ITM-1', 'menu_item_ids' => ['ITM-1'], 'stackable' => true]);
    $order = (string) Str::uuid();
    $lines = ['lines' => [['line_id' => 'L1', 'item_id' => 'ITM-88', 'net' => 1000], ['line_id' => 'L2', 'item_id' => 'ITM-1', 'net' => 3500]]];

    bonusHold($this->mei, $free, $order, $lines)->assertCreated()->assertJson(['discount' => 1000]);
    // Nothing is left of ITM-88 to earn on.
    bonusHold($this->mei, $onFree, $order, $lines)->assertStatus(422)->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'no_eligible_items']);
    bonusHold($this->mei, $onRest, $order, $lines)->assertCreated()->assertJson(['kind' => 'bonus_points', 'discount' => 0, 'lines' => null]);
});
