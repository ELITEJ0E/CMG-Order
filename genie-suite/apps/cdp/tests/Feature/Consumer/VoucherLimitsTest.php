<?php

use App\Customer\Members\Member;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| A Voucher's limits on its use (CDP HITL 31, group D4): uses per Member in a period, a daily cap per outlet, and
| whether it is stackable. The CDP enforces them when the app's backend holds a copy; a completion is never refused,
| so one reported late is counted all the same and the next hold is the one refused.
*/

beforeEach(function () {
    fakeGeniePos();
    // Tuesday 27 October 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
});

/**
 * Another moment: Keycloak's keys are read again, as their cache has lapsed.
 */
function laterOn(string $at): void
{
    test()->travelTo($at);
    test()->keycloak->discovery()->jwks();
}

/**
 * Hold a copy of the Voucher on the order for the Member, at the outlet, on a RM50 bill.
 *
 * @param  array<string, mixed>  $body
 */
function holdWithLimits(Member $member, Voucher $voucher, string $orderId, array $body = []): TestResponse
{
    return appPost('vouchers/reservations', [
        'member_id' => $member->id,
        'voucher_id' => $voucher->id,
        'order_id' => $orderId,
        'outlet_id' => 'OUT-12',
        'order_type' => 'pickup',
        'amount_due' => 5000,
        ...$body,
    ]);
}

/**
 * Genie POS reports the app order completed today (Malaysian), listing its reservations.
 *
 * @param  list<string>  $reservations
 */
function completeAppOrder(Member $member, string $orderId, array $reservations, string $outlet = 'OUT-12'): void
{
    deliver(paid($member, 4500, [
        'pos_order_id' => $orderId,
        'channel' => 'app',
        'order_type' => 'pickup',
        'outlet_id' => $outlet,
        'business_date' => now()->setTimezone('Asia/Kuala_Lumpur')->toDateString(),
        'completed_at' => now()->toIso8601ZuluString(),
        'reservations' => $reservations,
    ]));
}

/**
 * The Member's Voucher with these terms, and as many copies of it.
 *
 * @param  array<string, mixed>  $attributes
 */
function limitedVoucher(Member $member, array $attributes, int $copies = 1): Voucher
{
    $voucher = makeVoucher($attributes);

    foreach (range(1, $copies) as $ignored) {
        issueVoucher($voucher, $member);
    }

    return $voucher;
}

/**
 * @return array<string, string> each reservation's status, by its ID
 */
function holdStatuses(string ...$ids): array
{
    return CurrentTenant::run(3, fn (): array => Reservation::query()->whereKey($ids)->pluck('status', 'id')->map(fn ($status): string => $status->value)->all());
}

test('a Member uses a Voucher at most as many times as its terms allow in the period, from Monday for a week', function (string $period, string $refusedOn, string $allowedOn) {
    $voucher = limitedVoucher($this->mei, ['uses_per_member' => 1, 'uses_period' => $period, 'valid_until' => '2027-12-31'], copies: 2);
    $first = (string) Str::uuid();
    completeAppOrder($this->mei, $first, [holdWithLimits($this->mei, $voucher, $first)->assertCreated()->json('reservation_id')]);

    laterOn($refusedOn);
    holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertConflict()
        ->assertJsonPath('code', 'voucher_use_limit_reached')
        ->assertJsonPath('uses_per_member', 1)
        ->assertJsonPath('uses_period', $period);
    appGet("members/{$this->mei->id}/vouchers", ['outlet_id' => 'OUT-12'])->assertJsonPath('data.0.applicable', false)
        ->assertJsonPath('data.0.not_applicable_reason', 'use_limit_reached')
        ->assertJsonPath('data.0.uses_per_member', 1)
        ->assertJsonPath('data.0.uses_period', $period);

    laterOn($allowedOn);
    holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertCreated();
})->with([
    // 23:30 that night in Kuala Lumpur is still the same business day; 00:30 is the next.
    'a day' => ['day', '2026-10-27T15:30:00Z', '2026-10-27T16:30:00Z'],
    // Sunday 1 November, then Monday 2 November.
    'a week' => ['week', '2026-11-01T04:00:00Z', '2026-11-02T04:00:00Z'],
    'a month' => ['month', '2026-10-31T04:00:00Z', '2026-11-01T04:00:00Z'],
]);

test('in total, the limit lasts as long as the Voucher', function () {
    $voucher = limitedVoucher($this->mei, ['uses_per_member' => 2, 'uses_period' => 'total', 'valid_until' => '2027-12-31'], copies: 3);

    foreach (range(1, 2) as $ignored) {
        $order = (string) Str::uuid();
        completeAppOrder($this->mei, $order, [holdWithLimits($this->mei, $voucher, $order)->json('reservation_id')]);
    }

    laterOn('2027-06-01T04:00:00Z');
    holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertConflict()->assertJsonPath('code', 'voucher_use_limit_reached');
});

test('a hold on another order is a cart not yet paid: a hold that would pass the limit with it lets it go', function () {
    $voucher = limitedVoucher($this->mei, ['uses_per_member' => 1, 'uses_period' => 'day'], copies: 2);
    $cart = holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertCreated()->json('reservation_id');

    $now = holdWithLimits($this->mei, $voucher, $order = (string) Str::uuid())->assertCreated()->json('reservation_id');

    expect(holdStatuses($cart, $now))->toEqual([$cart => 'released', $now => 'held']);
});

test('a completion over the limit is used all the same, never refused; the next hold is refused', function () {
    $voucher = limitedVoucher($this->mei, ['uses_per_member' => 1, 'uses_period' => 'day'], copies: 3);
    $cart = (string) Str::uuid();
    $cartHold = holdWithLimits($this->mei, $voucher, $cart)->json('reservation_id');
    $order = (string) Str::uuid();
    $orderHold = holdWithLimits($this->mei, $voucher, $order)->json('reservation_id');

    // The till was offline: both orders were paid with the Voucher, and are reported once it is back.
    completeAppOrder($this->mei, $cart, [$cartHold]);
    completeAppOrder($this->mei, $order, [$orderHold]);

    expect(holdStatuses($cartHold, $orderHold))->toEqual([$cartHold => 'confirmed', $orderHold => 'confirmed']);
    holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertConflict()->assertJsonPath('code', 'voucher_use_limit_reached');
});

test('a voided order gives its use back', function () {
    $voucher = limitedVoucher($this->mei, ['uses_per_member' => 1, 'uses_period' => 'total'], copies: 2);
    $order = (string) Str::uuid();
    completeAppOrder($this->mei, $order, [holdWithLimits($this->mei, $voucher, $order)->json('reservation_id')]);
    holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertConflict();

    deliver(posEvent('OrderVoided', ['pos_order_id' => $order, 'order_version' => 2]));

    holdWithLimits($this->mei, $voucher, (string) Str::uuid())->assertCreated();
});

test('the daily cap per outlet counts every Member\'s uses there that day, and the other Members\' holds there now', function () {
    $voucher = makeVoucher(['daily_cap_per_outlet' => 1]);
    $ali = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456780']);
    $siti = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456781']);
    issueVoucher($voucher, $this->mei, $ali, $siti);

    $order = (string) Str::uuid();
    completeAppOrder($this->mei, $order, [holdWithLimits($this->mei, $voucher, $order)->json('reservation_id')]);

    holdWithLimits($ali, $voucher, (string) Str::uuid())->assertConflict()->assertJsonPath('code', 'voucher_outlet_cap_reached');
    appGet("members/{$ali->id}/vouchers", ['outlet_id' => 'OUT-12'])->assertJsonPath('data.0.not_applicable_reason', 'outlet_cap_reached');
    appGet("members/{$ali->id}/vouchers", ['outlet_id' => 'OUT-7'])->assertJsonPath('data.0.applicable', true);

    // Another outlet has its own cap, and Ali's hold there fills it for Siti.
    holdWithLimits($ali, $voucher, (string) Str::uuid(), ['outlet_id' => 'OUT-7'])->assertCreated();
    holdWithLimits($siti, $voucher, (string) Str::uuid(), ['outlet_id' => 'OUT-7'])->assertConflict()->assertJsonPath('code', 'voucher_outlet_cap_reached');

    // The next business day, the cap starts again.
    laterOn('2026-10-27T16:30:00Z');
    holdWithLimits($siti, $voucher, (string) Str::uuid())->assertCreated();
});

test('a test copy (Send to Test Members) counts toward no limit: a test order fills no outlet\'s cap', function () {
    $voucher = makeVoucher(['daily_cap_per_outlet' => 1]);
    $ali = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456780']);
    issueVoucher($voucher, $this->mei, $ali);
    CurrentTenant::run(3, fn () => MemberVoucher::query()->where('member_id', $this->mei->id)->update(['test' => true]));

    $order = (string) Str::uuid();
    $held = holdWithLimits($this->mei, $voucher, $order)->assertCreated()->json('reservation_id');
    // Held, but not yet completed: not another Member's hold there either.
    appGet("members/{$ali->id}/vouchers", ['outlet_id' => 'OUT-12'])->assertJsonPath('data.0.applicable', true);
    completeAppOrder($this->mei, $order, [$held]);

    holdWithLimits($ali, $voucher, (string) Str::uuid())->assertCreated();
});

test('holds of a Voucher with a daily cap per outlet are counted one at a time: it is locked before the cap is counted', function () {
    $capped = makeVoucher(['daily_cap_per_outlet' => 1]);
    $open = makeVoucher(['name' => 'No cap']);
    issueVoucher($capped, $this->mei);
    issueVoucher($open, $this->mei);
    $sql = [];
    DB::listen(function (QueryExecuted $query) use (&$sql): void {
        $sql[] = $query->sql;
    });

    holdWithLimits($this->mei, $capped, (string) Str::uuid())->assertCreated();
    $lock = collect($sql)->search(fn (string $query): bool => str_contains($query, 'from "vouchers"') && str_contains($query, 'for update'));
    $count = collect($sql)->search(fn (string $query): bool => str_contains($query, 'count(*)') && str_contains($query, '"pos_orders"."outlet_id"'));
    expect($lock)->toBeInt()->and($count)->toBeInt()->and($lock)->toBeLessThan($count);

    // Without a cap, holds of a popular Voucher wait on nothing.
    $sql = [];
    holdWithLimits($this->mei, $open, (string) Str::uuid())->assertCreated();
    expect(collect($sql)->contains(fn (string $query): bool => str_contains($query, 'from "vouchers"') && str_contains($query, 'for update')))->toBeFalse();
});

test('stackable discounts stay held together, each off what the others leave; one that is not takes their place', function () {
    $five = limitedVoucher($this->mei, ['name' => 'RM5 off', 'stackable' => true]);
    $tenth = limitedVoucher($this->mei, ['name' => '10% off', 'discount_type' => 'percent', 'amount' => null, 'percent' => 10, 'stackable' => true]);
    $alone = limitedVoucher($this->mei, ['name' => 'RM8 off', 'amount' => 800]);
    $order = (string) Str::uuid();

    $fiveHold = holdWithLimits($this->mei, $five, $order)->assertCreated()->assertJsonPath('discount', 500)->json('reservation_id');
    // 10% of the RM45 the RM5 leaves.
    $tenthHold = holdWithLimits($this->mei, $tenth, $order)->assertCreated()->assertJsonPath('discount', 450)->json('reservation_id');
    expect(holdStatuses($fiveHold, $tenthHold))->toEqual([$fiveHold => 'held', $tenthHold => 'held']);

    // Holding one again, for a new amount due, takes its own place only.
    $againHold = holdWithLimits($this->mei, $five, $order, ['amount_due' => 6000])->assertCreated()->assertJsonPath('discount', 500)->json('reservation_id');
    expect(holdStatuses($fiveHold, $tenthHold, $againHold))->toEqual([$fiveHold => 'released', $tenthHold => 'held', $againHold => 'held']);

    $aloneHold = holdWithLimits($this->mei, $alone, $order)->assertCreated()->assertJsonPath('discount', 800)->json('reservation_id');
    expect(holdStatuses($tenthHold, $againHold, $aloneHold))->toEqual([$tenthHold => 'released', $againHold => 'released', $aloneHold => 'held']);

    // And a stackable one does not stay beside one that is not.
    $tenthAgain = holdWithLimits($this->mei, $tenth, $order)->assertCreated()->assertJsonPath('discount', 500)->json('reservation_id');
    expect(holdStatuses($aloneHold, $tenthAgain))->toEqual([$aloneHold => 'released', $tenthAgain => 'held']);
    appGet("members/{$this->mei->id}/vouchers")->assertJsonPath('data.0.stackable', true);
});

test('stacked discounts on menu items take from what is left of each line, not the full line again (B1)', function () {
    $sixty = limitedVoucher($this->mei, ['name' => '60% off A', 'discount_type' => 'percent', 'amount' => null, 'percent' => 60, 'menu_item_ids' => ['A'], 'stackable' => true]);
    $five = limitedVoucher($this->mei, ['name' => 'RM5 off A', 'menu_item_ids' => ['A'], 'stackable' => true]);
    $all = limitedVoucher($this->mei, ['name' => 'A free', 'discount_type' => 'percent', 'amount' => null, 'percent' => 100, 'menu_item_ids' => ['A'], 'stackable' => true]);
    $order = (string) Str::uuid();
    $lines = ['lines' => [['line_id' => 'LA', 'item_id' => 'A', 'net' => 1000], ['line_id' => 'LB', 'item_id' => 'B', 'net' => 4000]]];

    $sixtyHold = holdWithLimits($this->mei, $sixty, $order, $lines)->assertCreated()->assertJson(['discount' => 600, 'lines' => [['line_id' => 'LA', 'discount' => 600]]])->json('reservation_id');
    // RM4 is left of A: RM5 off it takes RM4, not RM5.
    $fiveHold = holdWithLimits($this->mei, $five, $order, $lines)->assertCreated()->assertJson(['discount' => 400, 'lines' => [['line_id' => 'LA', 'discount' => 400]]])->json('reservation_id');
    // Nothing is left of A: refused, and the two stay held.
    holdWithLimits($this->mei, $all, $order, $lines)->assertStatus(422)->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'no_eligible_items']);
    expect(holdStatuses($sixtyHold, $fiveHold))->toEqual([$sixtyHold => 'held', $fiveHold => 'held']);
});

test('a line-level Voucher stacked after a discount on its item works out its units on what is left of the line (B1)', function () {
    $half = limitedVoucher($this->mei, ['name' => '50% off lattes', 'discount_type' => 'percent', 'amount' => null, 'percent' => 50, 'menu_item_ids' => ['LATTE'], 'stackable' => true]);
    $free = limitedVoucher($this->mei, ['name' => 'Latte B1F1', 'kind' => 'buy_1_free_1', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['LATTE'], 'stackable' => true]);
    $all = limitedVoucher($this->mei, ['name' => 'Lattes free', 'discount_type' => 'percent', 'amount' => null, 'percent' => 100, 'menu_item_ids' => ['LATTE'], 'stackable' => true]);
    $order = (string) Str::uuid();
    $lines = ['lines' => [['line_id' => 'L1', 'item_id' => 'LATTE', 'qty' => 2, 'unit_price' => 1200, 'net' => 2400]]];

    holdWithLimits($this->mei, $half, $order, $lines)->assertCreated()->assertJson(['discount' => 1200]);
    // Each latte is worth RM6 now: one of them free takes RM6.
    holdWithLimits($this->mei, $free, $order, $lines)->assertCreated()->assertJson(['discount' => 600, 'lines' => [['line_id' => 'L1', 'discount' => 600]]]);
    // RM6 is left of the line: 100% off it takes RM6.
    holdWithLimits($this->mei, $all, $order, $lines)->assertCreated()->assertJson(['discount' => 600]);
});

test('a whole-bill discount and a line-level Voucher stacked, either way round, each take off what the other left (B1)', function () {
    $order = ['lines' => [['line_id' => 'L1', 'item_id' => 'COMBO', 'qty' => 1, 'unit_price' => 3000, 'net' => 3000]], 'amount_due' => 3000];
    $tenth = fn (): Voucher => limitedVoucher($this->mei, ['name' => '10% off', 'discount_type' => 'percent', 'amount' => null, 'percent' => 10, 'stackable' => true]);
    $member = fn (): Voucher => limitedVoucher($this->mei, ['name' => 'Combo RM27', 'kind' => 'member_price', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['COMBO'], 'deal_price' => 2700, 'stackable' => true]);

    // 10% of RM30, then the combo at RM27: the whole-bill discount leaves the line as it was.
    $first = (string) Str::uuid();
    holdWithLimits($this->mei, $tenth(), $first, $order)->assertCreated()->assertJson(['discount' => 300, 'lines' => null]);
    holdWithLimits($this->mei, $member(), $first, $order)->assertCreated()->assertJson(['discount' => 300, 'lines' => [['line_id' => 'L1', 'discount' => 300]]]);

    // The combo at RM27 first, then 10% of the RM27 left.
    $second = (string) Str::uuid();
    holdWithLimits($this->mei, $member(), $second, $order)->assertCreated()->assertJson(['discount' => 300]);
    holdWithLimits($this->mei, $tenth(), $second, $order)->assertCreated()->assertJson(['discount' => 270, 'lines' => null]);
});

test('a hold released leaves its lines whole again for the next (B1)', function () {
    $sixty = limitedVoucher($this->mei, ['name' => '60% off A', 'discount_type' => 'percent', 'amount' => null, 'percent' => 60, 'menu_item_ids' => ['A'], 'stackable' => true]);
    $five = limitedVoucher($this->mei, ['name' => 'RM5 off A', 'menu_item_ids' => ['A'], 'stackable' => true]);
    $order = (string) Str::uuid();
    $lines = ['lines' => [['line_id' => 'LA', 'item_id' => 'A', 'net' => 1000], ['line_id' => 'LB', 'item_id' => 'B', 'net' => 4000]]];

    $sixtyHold = holdWithLimits($this->mei, $sixty, $order, $lines)->assertCreated()->assertJson(['discount' => 600])->json('reservation_id');
    appDelete("vouchers/reservations/{$sixtyHold}")->assertSuccessful();

    holdWithLimits($this->mei, $five, $order, $lines)->assertCreated()->assertJson(['discount' => 500, 'lines' => [['line_id' => 'LA', 'discount' => 500]]]);
});

test('an order completed with stacked discounts uses both copies', function () {
    $five = limitedVoucher($this->mei, ['stackable' => true]);
    $three = limitedVoucher($this->mei, ['name' => 'RM3 off', 'amount' => 300, 'stackable' => true]);
    $order = (string) Str::uuid();
    $holds = [holdWithLimits($this->mei, $five, $order)->json('reservation_id'), holdWithLimits($this->mei, $three, $order)->json('reservation_id')];

    completeAppOrder($this->mei, $order, $holds);

    expect(holdStatuses(...$holds))->toEqual([$holds[0] => 'confirmed', $holds[1] => 'confirmed']);
    appGet("members/{$this->mei->id}/vouchers")->assertJsonCount(0, 'data');
});

/**
 * A stackable Buy 1 Free 1 on Iced Milo (V14): the Member's, with as many copies.
 *
 * @param  array<string, mixed>  $attributes
 */
function miloVoucher(Member $member, int $copies, array $attributes = []): Voucher
{
    return limitedVoucher($member, ['name' => 'Milo B1F1', 'kind' => 'buy_1_free_1', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['MILO'], 'stackable' => true, ...$attributes], $copies);
}

/**
 * An order of so many Iced Milos at RM12, on one line, as the hold sends it.
 *
 * @return array<string, mixed>
 */
function milos(int $qty, array $more = []): array
{
    return ['lines' => [['line_id' => 'L1', 'item_id' => 'MILO', 'qty' => $qty, 'unit_price' => 1200, 'net' => $qty * 1200]], 'amount_due' => $qty * 1200, ...$more];
}

test('another use of a stackable line-level Voucher keeps its holds on the order and takes the next set, each on its own copy', function () {
    $voucher = miloVoucher($this->mei, copies: 3);
    $order = (string) Str::uuid();

    $first = holdWithLimits($this->mei, $voucher, $order, milos(4))->assertCreated()->assertJson(['discount' => 1200, 'lines' => [['line_id' => 'L1', 'discount' => 1200]]]);
    $second = holdWithLimits($this->mei, $voucher, $order, milos(4, ['another_use' => true]))->assertCreated()->assertJson(['discount' => 1200, 'lines' => [['line_id' => 'L1', 'discount' => 1200]]]);
    expect($second->json('member_voucher_id'))->not->toBe($first->json('member_voucher_id'))
        ->and(holdStatuses($first->json('reservation_id'), $second->json('reservation_id')))->toEqual([$first->json('reservation_id') => 'held', $second->json('reservation_id') => 'held']);

    // The four Milos make two sets: a third is refused, and the two stay held.
    holdWithLimits($this->mei, $voucher, $order, milos(4, ['another_use' => true]))->assertStatus(422)->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'not_enough_items']);
    expect(holdStatuses($first->json('reservation_id'), $second->json('reservation_id')))->toEqual([$first->json('reservation_id') => 'held', $second->json('reservation_id') => 'held']);

    // Without `another_use`, holding it again re-prices the order (D6): its holds there go, and it is held once.
    $again = holdWithLimits($this->mei, $voucher, $order, milos(6))->assertCreated()->assertJson(['discount' => 1200]);
    expect(holdStatuses($first->json('reservation_id'), $second->json('reservation_id'), $again->json('reservation_id')))
        ->toEqual([$first->json('reservation_id') => 'released', $second->json('reservation_id') => 'released', $again->json('reservation_id') => 'held']);
});

test('another use with no copy left is refused as every copy held on the order', function () {
    $voucher = miloVoucher($this->mei, copies: 2);
    $order = (string) Str::uuid();

    holdWithLimits($this->mei, $voucher, $order, milos(6))->assertCreated();
    holdWithLimits($this->mei, $voucher, $order, milos(6, ['another_use' => true]))->assertCreated()->assertJson(['discount' => 1200]);
    holdWithLimits($this->mei, $voucher, $order, milos(6, ['another_use' => true]))->assertConflict()->assertJsonPath('code', 'voucher_all_held_on_order');
});

test('another use is only for a stackable line-level Voucher', function () {
    $alone = miloVoucher($this->mei, copies: 2, attributes: ['stackable' => false]);
    $five = limitedVoucher($this->mei, ['name' => 'RM5 off', 'stackable' => true], copies: 2);
    $order = (string) Str::uuid();

    $held = holdWithLimits($this->mei, $alone, $order, milos(4))->assertCreated()->json('reservation_id');
    holdWithLimits($this->mei, $alone, $order, milos(4, ['another_use' => true]))->assertStatus(422)->assertJsonPath('code', 'voucher_not_repeatable');
    holdWithLimits($this->mei, $five, $order, ['another_use' => true])->assertStatus(422)->assertJsonPath('code', 'voucher_not_repeatable');
    // Refused, it lets nothing go.
    expect(holdStatuses($held))->toEqual([$held => 'held']);
    holdWithLimits($this->mei, $alone, $order, milos(4, ['another_use' => false]))->assertCreated();
});

test('each use counts toward the Member\'s uses: a hold on another order goes first, then the order\'s own fill the limit', function () {
    $voucher = miloVoucher($this->mei, copies: 3, attributes: ['uses_per_member' => 2, 'uses_period' => 'total']);
    $cart = (string) Str::uuid();
    $order = (string) Str::uuid();

    $cartHold = holdWithLimits($this->mei, $voucher, $cart, milos(2))->assertCreated()->json('reservation_id');
    $one = holdWithLimits($this->mei, $voucher, $order, milos(6))->assertCreated()->json('reservation_id');
    $two = holdWithLimits($this->mei, $voucher, $order, milos(6, ['another_use' => true]))->assertCreated()->json('reservation_id');
    expect(holdStatuses($cartHold, $one, $two))->toEqual([$cartHold => 'released', $one => 'held', $two => 'held']);

    holdWithLimits($this->mei, $voucher, $order, milos(6, ['another_use' => true]))->assertConflict()->assertJsonPath('code', 'voucher_use_limit_reached');
    expect(holdStatuses($one, $two))->toEqual([$one => 'held', $two => 'held']);
});

test('each use counts toward the outlet\'s daily cap, the order\'s own uses kept there too', function () {
    $voucher = miloVoucher($this->mei, copies: 3, attributes: ['daily_cap_per_outlet' => 2]);
    $order = (string) Str::uuid();

    holdWithLimits($this->mei, $voucher, $order, milos(6))->assertCreated();
    holdWithLimits($this->mei, $voucher, $order, milos(6, ['another_use' => true]))->assertCreated();
    holdWithLimits($this->mei, $voucher, $order, milos(6, ['another_use' => true]))->assertConflict()->assertJsonPath('code', 'voucher_outlet_cap_reached');
});

test('an order completed with two uses uses both copies; a void gives both back', function () {
    $voucher = miloVoucher($this->mei, copies: 2);
    $order = (string) Str::uuid();
    $holds = [
        holdWithLimits($this->mei, $voucher, $order, milos(4))->json('reservation_id'),
        holdWithLimits($this->mei, $voucher, $order, milos(4, ['another_use' => true]))->json('reservation_id'),
    ];

    completeAppOrder($this->mei, $order, $holds);

    expect(holdStatuses(...$holds))->toEqual([$holds[0] => 'confirmed', $holds[1] => 'confirmed']);
    appGet("members/{$this->mei->id}/vouchers")->assertJsonCount(0, 'data');

    deliver(posEvent('OrderVoided', ['pos_order_id' => $order, 'order_version' => 2]));

    appGet("members/{$this->mei->id}/vouchers")->assertJsonPath('data.0.copies', 2);
});

test('releasing one use keeps the other; the next use takes the set the released one had', function () {
    $voucher = miloVoucher($this->mei, copies: 3);
    $order = (string) Str::uuid();
    $lines = ['lines' => [['line_id' => 'L1', 'item_id' => 'MILO', 'qty' => 2, 'unit_price' => 1200, 'net' => 2400], ['line_id' => 'L2', 'item_id' => 'MILO', 'qty' => 2, 'unit_price' => 1000, 'net' => 2000]], 'amount_due' => 4400];

    $one = holdWithLimits($this->mei, $voucher, $order, $lines)->assertCreated()->assertJson(['discount' => 1000])->json('reservation_id');
    $two = holdWithLimits($this->mei, $voucher, $order, [...$lines, 'another_use' => true])->assertCreated()->assertJson(['discount' => 1000, 'lines' => [['line_id' => 'L2', 'discount' => 1000]]])->json('reservation_id');
    appDelete("vouchers/reservations/{$one}")->assertSuccessful();

    expect(holdStatuses($one, $two))->toEqual([$one => 'released', $two => 'held']);
    holdWithLimits($this->mei, $voucher, $order, [...$lines, 'another_use' => true])->assertCreated()->assertJson(['discount' => 1000, 'lines' => [['line_id' => 'L2', 'discount' => 1000]]]);
    holdWithLimits($this->mei, $voucher, $order, [...$lines, 'another_use' => true])->assertStatus(422)->assertJsonPath('reason', 'not_enough_items');
});

test('a Free item\'s further use needs the minimum spend again, its free units not counted', function () {
    $voucher = limitedVoucher($this->mei, ['name' => 'Free tea', 'kind' => 'free_item', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['TEA'], 'min_spend' => 3000, 'stackable' => true], copies: 3);
    $order = (string) Str::uuid();
    $lines = ['lines' => [['line_id' => 'L1', 'item_id' => 'MEAL', 'qty' => 1, 'unit_price' => 5900, 'net' => 5900], ['line_id' => 'L2', 'item_id' => 'TEA', 'qty' => 2, 'unit_price' => 400, 'net' => 800]], 'amount_due' => 6700];

    holdWithLimits($this->mei, $voucher, $order, $lines)->assertCreated()->assertJson(['discount' => 400]);
    // RM67 less two free teas is RM59, short of twice RM30.
    holdWithLimits($this->mei, $voucher, $order, [...$lines, 'another_use' => true])->assertStatus(422)->assertJsonPath('reason', 'min_spend_not_met');
    holdWithLimits($this->mei, $voucher, $order, [...$lines, 'amount_due' => 6800, 'another_use' => true])->assertCreated()->assertJson(['discount' => 400]);
});

test('a use whose hold lapsed is let go, and its units are free for the next use', function () {
    $voucher = miloVoucher($this->mei, copies: 2);
    $order = (string) Str::uuid();
    $lapsed = holdWithLimits($this->mei, $voucher, $order, milos(2))->assertCreated()->json('reservation_id');

    laterOn('2026-10-27T07:00:00Z');
    holdWithLimits($this->mei, $voucher, $order, milos(2, ['another_use' => true]))->assertCreated()->assertJson(['discount' => 1200]);
    expect(holdStatuses($lapsed))->toEqual([$lapsed => 'released']);
});

test('a different stackable Voucher held between two uses of a Buy 1 Free 1 takes from what the first use left, and the second use from what both left', function () {
    $voucher = miloVoucher($this->mei, copies: 3);
    $tenPercent = limitedVoucher($this->mei, ['name' => '10% off Milo', 'discount_type' => 'percent', 'amount' => null, 'percent' => 10, 'menu_item_ids' => ['MILO'], 'stackable' => true]);
    $order = (string) Str::uuid();

    holdWithLimits($this->mei, $voucher, $order, milos(4))->assertCreated()->assertJson(['discount' => 1200]);
    // 10% of the RM36 the first use left of the line.
    holdWithLimits($this->mei, $tenPercent, $order, milos(4))->assertCreated()->assertJson(['discount' => 360]);
    holdWithLimits($this->mei, $voucher, $order, milos(4, ['another_use' => true]))->assertCreated()->assertJson(['discount' => 1020]);
});

test('an old hold stored before V14, whose lines keep no units, is released when another use arrives, not kept to be taken again', function () {
    $voucher = miloVoucher($this->mei, copies: 3);
    $order = (string) Str::uuid();
    $old = holdWithLimits($this->mei, $voucher, $order, milos(4))->assertCreated()->json('reservation_id');
    // As held before V14: `{line_id, discount}` only.
    Reservation::query()->whereKey($old)->update(['lines' => [['line_id' => 'L1', 'discount' => 1200]]]);

    $new = holdWithLimits($this->mei, $voucher, $order, milos(4, ['another_use' => true]))->assertCreated()->assertJson(['discount' => 1200])->json('reservation_id');

    expect(holdStatuses($old, $new))->toEqual([$old => 'released', $new => 'held']);
});

test('a full refund of an order with two uses gives both copies back', function () {
    $voucher = miloVoucher($this->mei, copies: 2);
    $order = (string) Str::uuid();
    $holds = [
        holdWithLimits($this->mei, $voucher, $order, milos(4))->json('reservation_id'),
        holdWithLimits($this->mei, $voucher, $order, milos(4, ['another_use' => true]))->json('reservation_id'),
    ];
    completeAppOrder($this->mei, $order, $holds);
    appGet("members/{$this->mei->id}/vouchers")->assertJsonCount(0, 'data');

    deliver(posEvent('OrderRefunded', ['pos_order_id' => $order, 'order_version' => 2, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => 4500]], 'refund_total' => 4500]));

    appGet("members/{$this->mei->id}/vouchers")->assertJsonPath('data.0.copies', 2);
});
