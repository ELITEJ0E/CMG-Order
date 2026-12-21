<?php

use App\Customer\Members\AnonymiseMember;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    fakeGeniePos();
    // Tuesday, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
    $this->voucher = makeVoucher();
    issueVoucher($this->voucher, $this->member);
    $this->copy = copyOf($this->voucher, $this->member)->id;
    // Mei's order in the mobile app, whose bill the app's backend says is RM21.90 before tax.
    $this->order = (string) Str::uuid();
});

/**
 * Hold the Voucher on Mei's order, or as the body says.
 *
 * @param  array<string, mixed>  $body
 */
function holdVoucher(array $body = []): TestResponse
{
    return appPost('vouchers/reservations', [
        'member_id' => test()->member->id,
        'voucher_id' => test()->voucher->id,
        'order_id' => test()->order,
        'outlet_id' => 'OUT-12',
        'order_type' => 'pickup',
        'amount_due' => 2190,
        ...$body,
    ]);
}

/**
 * The order the app sent on, reported by Genie POS once completed (D10), listing the reservations it used.
 *
 * @param  list<string>  $reservations
 * @return array<string, mixed>
 */
function appOrderCompleted(string $orderId, array $reservations, int $collected = 1690): array
{
    return paid(test()->member, $collected, ['pos_order_id' => $orderId, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => $reservations]);
}

/**
 * @return array{string, string|null}
 */
function copyStatus(string $copyId): array
{
    $copy = CurrentTenant::run(3, fn (): MemberVoucher => MemberVoucher::query()->findOrFail($copyId));

    return [$copy->status->value, $copy->reservation_id];
}

/**
 * @return list<array{string, string}> [order, status] of the Voucher reservations, oldest first
 */
function voucherHolds(): array
{
    return CurrentTenant::run(3, fn (): array => Reservation::query()->where('kind', 'voucher')->orderBy('created_at')->orderBy('id')->get()
        ->map(fn (Reservation $reservation): array => [$reservation->pos_order_id, $reservation->status->value])->all());
}

test('the app holds a Voucher from the Member\'s Wallet on an order, and the order Genie POS reports completed uses it', function () {
    appGet("members/{$this->member->id}/vouchers")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0', [
        'voucher_id' => $this->voucher->id,
        'copies' => 1,
        'direct' => false,
        'name' => 'RM5 off',
        'description' => null,
        'kind' => 'discount',
        'discount_type' => 'amount',
        'amount' => 500,
        'percent' => null,
        'max_discount' => null,
        'min_spend' => 0,
        'menu_item_ids' => null,
        'points_multiplier' => null,
        'deal_item_ids' => null,
        'get_item_id' => null,
        'buy_qty' => null,
        'get_qty' => null,
        'get_percent' => null,
        'deal_price' => null,
        'valid_from' => '2026-01-01',
        'valid_until' => '2026-12-31',
        'outlet_ids' => null,
        'order_types' => null,
        'days' => null,
        'times' => null,
        'not_on_public_holidays' => false,
        'uses_per_member' => null,
        'uses_period' => 'total',
        'stackable' => false,
        'applicable' => true,
        'not_applicable_reason' => null,
        'discount' => null,
        'holds' => [],
    ]);

    $reservation = holdVoucher()->assertCreated()->assertExactJson([
        'reservation_id' => CurrentTenant::run(3, fn () => Reservation::query()->sole()->id),
        'member_id' => $this->member->id,
        'voucher_id' => $this->voucher->id,
        'member_voucher_id' => $this->copy,
        'order_id' => $this->order,
        'kind' => 'discount',
        'discount' => 500,
        'lines' => null,
        'currency' => 'MYR',
        'status' => 'held',
        'held_until' => '2026-10-27T06:00:00Z',
    ])->json('reservation_id');
    appGet("members/{$this->member->id}/vouchers")->assertJsonPath('data.0.holds', [['reservation_id' => $reservation, 'order_id' => $this->order, 'discount' => 500, 'kind' => 'discount', 'held_until' => '2026-10-27T06:00:00Z']]);

    deliver(appOrderCompleted($this->order, [$reservation]));

    expect(copyStatus($this->copy))->toBe(['used', $reservation])
        ->and(voucherHolds())->toBe([[$this->order, 'confirmed']])
        ->and(ledger($this->member))->toBe([]);
    appGet("members/{$this->member->id}/vouchers")->assertOk()->assertJsonCount(0, 'data');
    holdVoucher(['order_id' => (string) Str::uuid()])->assertNotFound()->assertJson(['code' => 'voucher_not_found']);
});

/**
 * Mei's copies of the Voucher in the order a hold takes them (13f, D4), after the Broadcast's copy of 12:00: a
 * Reward's bought at 13:00, and an Automation run's at 14:00.
 *
 * @return array{automation: string, campaign: string, reward: string}
 */
function stackedCopies(): array
{
    $add = function (IssueSource $source): string {
        test()->travel(1)->hours();
        test()->keycloak->discovery()->jwks();

        return CurrentTenant::run(3, fn (): string => app(VoucherWallets::class)->addCopy(test()->voucher, test()->member->id, $source)->id);
    };
    $reward = $add(IssueSource::reward(1, 'RM5 off for points'));
    $automation = $add(IssueSource::automationRun(1, 'Birthday'));

    return ['automation' => $automation, 'campaign' => test()->copy, 'reward' => $reward];
}

test('the CDP picks the copy a hold takes: an outreach\'s first, the newest first, then a bought one (13f)', function () {
    $copies = stackedCopies();

    $taken = array_map(fn (): string => holdVoucher(['order_id' => (string) Str::uuid()])->assertCreated()
        ->assertJsonPath('voucher_id', $this->voucher->id)->json('member_voucher_id'), [1, 2, 3]);

    expect($taken)->toBe([$copies['automation'], $copies['campaign'], $copies['reward']]);
    appGet("members/{$this->member->id}/vouchers")->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.copies', 3)
        ->assertJsonCount(3, 'data.0.holds');
});

test('a copy held on another order is taken only when none is free, and that order lets it go (13f, D5)', function () {
    $copies = stackedCopies();
    [$first, $second, $third, $fourth] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];

    foreach ([$first, $second, $third] as $order) {
        holdVoucher(['order_id' => $order])->assertCreated();
    }

    holdVoucher(['order_id' => $fourth])->assertCreated()->assertJsonPath('member_voucher_id', $copies['automation']);
    expect(voucherHolds())->toBe([[$first, 'released'], [$second, 'held'], [$third, 'held'], [$fourth, 'held']]);
});

test('holding the Voucher again on the same order lets the first hold go and picks again (13f, D6)', function () {
    stackedCopies();

    $copy = holdVoucher()->assertCreated()->json('member_voucher_id');
    holdVoucher(['amount_due' => 300])->assertCreated()->assertJson(['member_voucher_id' => $copy, 'discount' => 300]);

    expect(voucherHolds())->toBe([[$this->order, 'released'], [$this->order, 'held']]);
});

test('the Wallet lists the Vouchers the Member can still use, soonest to expire first, and says whether each applies to the order', function () {
    $friday = makeVoucher(['name' => 'Friday 10%', 'discount_type' => 'percent', 'amount' => null, 'percent' => 10, 'max_discount' => 1000, 'days' => [5], 'valid_until' => '2026-11-30']);
    $outlet = makeVoucher(['name' => 'OUT-7 only', 'outlet_ids' => ['OUT-7'], 'valid_until' => '2026-11-15']);
    $big = makeVoucher(['name' => 'RM10 off RM50', 'amount' => 1000, 'min_spend' => 5000, 'valid_until' => '2026-11-07']);
    $delivery = makeVoucher(['name' => 'Delivery', 'order_types' => ['delivery'], 'valid_until' => '2026-11-08']);
    $later = makeVoucher(['name' => 'From November', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-09']);
    $afternoon = makeVoucher(['name' => 'Tea time', 'times' => [['starts_at' => '14:00', 'ends_at' => '17:00']], 'valid_until' => '2026-11-10']);
    $ended = makeVoucher(['name' => 'Ended']);
    $lapsing = makeVoucher(['name' => 'Ends Thursday', 'valid_until' => '2026-10-29']);
    $used = makeVoucher(['name' => 'Used']);

    foreach ([$friday, $outlet, $big, $delivery, $later, $afternoon, $ended, $lapsing, $used] as $voucher) {
        issueVoucher($voucher, $this->member);
    }

    CurrentTenant::run(3, function () use ($ended, $used) {
        $ended->forceFill(['ended_at' => now()])->save();
        MemberVoucher::query()->where('voucher_id', $used->id)->update(['status' => 'used', 'used_at' => now()]);
    });

    $rows = fn (array $query = []): array => array_map(
        fn (array $voucher): array => [$voucher['name'], $voucher['not_applicable_reason'], $voucher['discount']],
        appGet("members/{$this->member->id}/vouchers", $query)->assertOk()->json('data'),
    );

    // Without the order, only the dates and the hours are checked.
    expect($rows())->toBe([
        ['Ends Thursday', null, null],
        ['RM10 off RM50', null, null],
        ['Delivery', null, null],
        ['From November', 'not_yet_valid', null],
        ['Tea time', 'outside_hours', null],
        ['OUT-7 only', null, null],
        ['Friday 10%', 'outside_hours', null],
        ['RM5 off', null, null],
    ])->and($rows(['outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190]))->toBe([
        ['Ends Thursday', null, 500],
        ['RM10 off RM50', 'min_spend_not_met', null],
        ['Delivery', 'order_type_not_eligible', null],
        ['From November', 'not_yet_valid', null],
        ['Tea time', 'outside_hours', null],
        ['OUT-7 only', 'outlet_not_eligible', null],
        ['Friday 10%', 'outside_hours', null],
        ['RM5 off', null, 500],
    ]);

    // Friday at 15:00, at OUT-7, for delivery: Thursday's has expired, and 10% of RM150 is capped at RM10.
    $this->travelTo('2026-10-30T07:00:00Z');
    // Keycloak's discovery and keys are fetched again once the cached ones are stale.
    $this->keycloak->discovery()->jwks();
    expect($rows(['outlet_id' => 'OUT-7', 'order_type' => 'delivery', 'amount_due' => 15000]))->toBe([
        ['RM10 off RM50', null, 1000],
        ['Delivery', null, 500],
        ['From November', 'not_yet_valid', null],
        ['Tea time', null, 500],
        ['OUT-7 only', null, 500],
        ['Friday 10%', null, 1000],
        ['RM5 off', null, 500],
    ]);

    // At 17:00 tea time is over.
    $this->travelTo('2026-10-30T09:00:00Z');
    $this->keycloak->discovery()->jwks();
    expect($rows()[3])->toBe(['Tea time', 'outside_hours', null]);
});

test('the Voucher is held only when its terms let it apply to the order now', function (array $terms, array $order, int $status, string $code, ?string $reason) {
    CurrentTenant::run(3, fn () => Voucher::query()->whereKey($this->voucher->id)->update($terms));

    $response = holdVoucher($order)->assertStatus($status)->assertJson(['code' => $code]);

    expect($response->json('reason'))->toBe($reason)
        ->and(voucherHolds())->toBe([]);
})->with([
    'not yet valid' => [['valid_from' => '2026-10-28'], [], 422, 'voucher_not_applicable', 'not_yet_valid'],
    'expired' => [['valid_until' => '2026-10-26'], [], 409, 'voucher_expired', null],
    'another day' => [['days' => '[1,3,5]'], [], 422, 'voucher_not_applicable', 'outside_hours'],
    'another time' => [['times' => '[{"starts_at":"14:00","ends_at":"17:00"},{"starts_at":"18:00","ends_at":"24:00"}]'], [], 422, 'voucher_not_applicable', 'outside_hours'],
    'another outlet' => [['outlet_ids' => '["OUT-7"]'], [], 422, 'voucher_not_applicable', 'outlet_not_eligible'],
    'another order type' => [['order_types' => '["dine_in","delivery"]'], [], 422, 'voucher_not_applicable', 'order_type_not_eligible'],
    'below the minimum spend' => [['min_spend' => 3000], [], 422, 'voucher_not_applicable', 'min_spend_not_met'],
    'ended' => [['ended_at' => '2026-10-27T03:00:00Z'], [], 409, 'voucher_ended', null],
]);

test('a Voucher is held in any of its times in the day, and not on the public holidays most states keep when its terms say so', function () {
    // Tuesday noon in Malaysia: in the second time, which ends at 12:30.
    CurrentTenant::run(3, fn () => Voucher::query()->whereKey($this->voucher->id)->update(['times' => '[{"starts_at":"07:00","ends_at":"08:00"},{"starts_at":"11:30","ends_at":"12:30"}]']));
    holdVoucher()->assertCreated();

    appGet("members/{$this->member->id}/vouchers")->assertOk()
        ->assertJsonPath('data.0.times', [['starts_at' => '07:00', 'ends_at' => '08:00'], ['starts_at' => '11:30', 'ends_at' => '12:30']])
        ->assertJsonPath('data.0.not_on_public_holidays', false);

    // Christmas Day, national, at 3pm, out of its times too: the holiday is said first.
    CurrentTenant::run(3, fn () => Voucher::query()->whereKey($this->voucher->id)->update(['not_on_public_holidays' => true]));
    $this->travelTo('2026-12-25T07:00:00Z');
    $this->keycloak->discovery()->jwks();
    holdVoucher(['order_id' => (string) Str::uuid()])->assertUnprocessable()->assertJson(['code' => 'voucher_not_applicable', 'reason' => 'public_holiday']);
    expect(appGet("members/{$this->member->id}/vouchers")->assertOk()->json('data.0'))
        ->toMatchArray(['not_on_public_holidays' => true, 'applicable' => false, 'not_applicable_reason' => 'public_holiday']);

    // Deepavali, kept in 15 of the 16 states, at noon: a holiday too.
    $this->travelTo('2026-11-08T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    holdVoucher(['order_id' => (string) Str::uuid()])->assertUnprocessable()->assertJson(['reason' => 'public_holiday']);

    // The next day, Deepavali's replacement in 12 states, too; the day after, Tuesday, is not one.
    $this->travelTo('2026-11-09T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    holdVoucher(['order_id' => (string) Str::uuid()])->assertUnprocessable()->assertJson(['reason' => 'public_holiday']);
    $this->travelTo('2026-11-10T04:00:00Z');
    $this->keycloak->discovery()->jwks();
    holdVoucher(['order_id' => (string) Str::uuid()])->assertCreated();
});

test('the discount is never more than the amount due, and a percentage is capped', function () {
    holdVoucher(['amount_due' => 300])->assertCreated()->assertJson(['discount' => 300]);

    $percent = makeVoucher(['name' => '15% up to RM10', 'discount_type' => 'percent', 'amount' => null, 'percent' => 15, 'max_discount' => 1000]);
    issueVoucher($percent, $this->member);

    holdVoucher(['voucher_id' => $percent->id, 'amount_due' => 2190])->assertCreated()->assertJson(['discount' => 328]);
    holdVoucher(['voucher_id' => $percent->id, 'amount_due' => 9000])->assertCreated()->assertJson(['discount' => 1000]);
});

test('holding another Voucher on the order takes the place of the one held, and holding a Voucher on another order moves it', function () {
    $other = makeVoucher(['name' => 'RM3 off', 'amount' => 300]);
    issueVoucher($other, $this->member);

    holdVoucher()->assertCreated();
    holdVoucher(['voucher_id' => $other->id])->assertCreated()->assertJson(['discount' => 300]);
    expect(voucherHolds())->toBe([[$this->order, 'released'], [$this->order, 'held']]);

    $next = (string) Str::uuid();
    holdVoucher(['voucher_id' => $other->id, 'order_id' => $next])->assertCreated();
    expect(voucherHolds())->toBe([[$this->order, 'released'], [$this->order, 'released'], [$next, 'held']]);
});

test('a Voucher and points can both be used on one order', function () {
    enableLoyalty(['points_to_cash' => true]);
    deliver(paid($this->member, 100000, ['pos_order_id' => 'ORD-1']));

    $points = appPost('points/reservations', ['member_id' => $this->member->id, 'order_id' => $this->order, 'outlet_id' => 'OUT-12', 'amount_due' => 2190, 'points' => 1000])
        ->assertCreated()->json('reservation_id');
    // The app's backend took the points' RM10 off first.
    $voucher = holdVoucher(['amount_due' => 1190])->assertCreated()->json('reservation_id');

    deliver(appOrderCompleted($this->order, [$points, $voucher], collected: 690));

    expect(copyStatus($this->copy))->toBe(['used', $voucher])
        ->and(array_column(ledger($this->member), 0))->toBe(['earn', 'redeem', 'earn']);
});

test('a released Voucher is free again, the release is safe to repeat, and a used one cannot be released', function () {
    $reservation = holdVoucher()->assertCreated()->json('reservation_id');

    appDelete("vouchers/reservations/{$reservation}")->assertOk()->assertJson(['status' => 'released']);
    appDelete("vouchers/reservations/{$reservation}")->assertOk()->assertJson(['status' => 'released']);
    appGet("members/{$this->member->id}/vouchers")->assertJsonPath('data.0.holds', []);

    $again = holdVoucher()->assertCreated()->json('reservation_id');
    deliver(appOrderCompleted($this->order, [$again]));

    appDelete("vouchers/reservations/{$again}")->assertConflict()->assertJson(['code' => 'reservation_spent']);
    appDelete('vouchers/reservations/'.Str::uuid())->assertNotFound()->assertJson(['code' => 'reservation_not_found']);
});

test('a hold lapses, and an order that lists it later still uses the Voucher, late', function () {
    $reservation = holdVoucher()->assertCreated()->json('reservation_id');

    $this->travel(3)->hours();
    $this->keycloak->discovery()->jwks();
    $this->artisan('reservations:expire')->assertSuccessful();
    expect(voucherHolds())->toBe([[$this->order, 'expired']]);

    deliver(appOrderCompleted($this->order, [$reservation]));

    expect(copyStatus($this->copy))->toBe(['used', $reservation])
        ->and(CurrentTenant::run(3, fn () => Reservation::query()->sole()->confirmed_late))->toBeTrue();
});

test('a late completion uses the Voucher, and lets go of its hold on another order', function () {
    $first = holdVoucher()->assertCreated()->json('reservation_id');
    $next = (string) Str::uuid();
    holdVoucher(['order_id' => $next])->assertCreated();

    deliver(appOrderCompleted($this->order, [$first]));

    expect(copyStatus($this->copy))->toBe(['used', $first])
        ->and(voucherHolds())->toBe([[$this->order, 'confirmed'], [$next, 'released']]);
});

test('a Voucher held before it was ended can still be used', function () {
    $reservation = holdVoucher()->assertCreated()->json('reservation_id');
    CurrentTenant::run(3, fn () => $this->voucher->forceFill(['ended_at' => now()])->save());

    deliver(appOrderCompleted($this->order, [$reservation]));

    expect(copyStatus($this->copy))->toBe(['used', $reservation]);
});

test('a Voucher is held only for the Member\'s own copy, on an order not yet completed', function () {
    $other = Member::factory()->create(['tenant_id' => 3, 'phone' => '60198765432']);

    holdVoucher(['member_id' => $other->id])->assertNotFound()->assertJson(['code' => 'voucher_not_found']);
    holdVoucher(['voucher_id' => 999999])->assertNotFound()->assertJson(['code' => 'voucher_not_found']);
    holdVoucher(['member_id' => (string) Str::uuid()])->assertNotFound()->assertJson(['code' => 'member_not_found']);
    appGet('members/'.Str::uuid().'/vouchers')->assertNotFound()->assertJson(['code' => 'member_not_found']);
    appGet('members/not-a-member/vouchers')->assertNotFound()->assertJson(['code' => 'member_not_found']);

    deliver(appOrderCompleted($this->order, []));
    holdVoucher()->assertConflict()->assertJson(['code' => 'order_completed']);
});

test('the request is checked', function (array $body) {
    holdVoucher($body)->assertStatus(400)->assertJson(['code' => 'invalid_request']);
})->with([
    'an order type the CDP does not know' => [['order_type' => 'takeaway']],
    'no outlet' => [['outlet_id' => null]],
    'a negative amount' => [['amount_due' => -1]],
    'a hold beyond 72 hours' => [['hold_until' => '2026-10-30T04:00:01Z']],
    'a line with no line_id' => [['lines' => [['item_id' => 'ITM-1', 'net' => 500]]]],
    'two lines with one line_id' => [['lines' => [['line_id' => 'L1', 'item_id' => 'ITM-1', 'net' => 500], ['line_id' => 'L1', 'item_id' => 'ITM-2', 'net' => 300]]]],
    'a line of no units' => [['lines' => [['line_id' => 'L1', 'item_id' => 'ITM-1', 'qty' => 0, 'unit_price' => 500, 'net' => 0]]]],
    'a negative unit price' => [['lines' => [['line_id' => 'L1', 'item_id' => 'ITM-1', 'qty' => 1, 'unit_price' => -1, 'net' => 0]]]],
]);

test('the Wallet gives a line-level Voucher\'s deal; its discount waits for lines with their quantities and unit prices', function () {
    $bundle = makeVoucher(['name' => 'Combo and drink RM15', 'kind' => 'bundle', 'discount_type' => null, 'amount' => null, 'deal_item_ids' => ['COMBO', 'DRINK'], 'deal_price' => 1500]);
    issueVoucher($bundle, $this->member);
    $entry = fn (array $query): array => collect(appGet("members/{$this->member->id}/vouchers", $query)->assertOk()->json('data'))->firstWhere('voucher_id', $bundle->id);

    expect($entry(['amount_due' => 1880]))->toMatchArray([
        'kind' => 'bundle',
        'discount_type' => null,
        'amount' => null,
        'deal_item_ids' => ['COMBO', 'DRINK'],
        'get_item_id' => null,
        'buy_qty' => null,
        'get_qty' => null,
        'get_percent' => null,
        'deal_price' => 1500,
        'applicable' => true,
        'discount' => null,
    ])
        // Lines without their quantities: its checks on them wait for the hold.
        ->and($entry(['amount_due' => 1880, 'lines' => [['line_id' => 'L1', 'item_id' => 'COMBO', 'net' => 1290]]]))->toMatchArray(['applicable' => true, 'discount' => null])
        ->and($entry(['amount_due' => 1290, 'lines' => [['line_id' => 'L1', 'item_id' => 'COMBO', 'qty' => 1, 'unit_price' => 1290, 'net' => 1290]]]))
        ->toMatchArray(['applicable' => false, 'not_applicable_reason' => 'not_enough_items', 'discount' => null])
        ->and($entry(['amount_due' => 1880, 'lines' => [
            ['line_id' => 'L1', 'item_id' => 'COMBO', 'qty' => 1, 'unit_price' => 1290, 'net' => 1290],
            ['line_id' => 'L2', 'item_id' => 'DRINK', 'qty' => 1, 'unit_price' => 590, 'net' => 590],
        ]]))->toMatchArray(['applicable' => true, 'discount' => 380]);
});

test('a hold lasts until the time asked, up to 72 hours', function () {
    holdVoucher(['hold_until' => '2026-10-30T04:00:00Z'])->assertCreated()->assertJson(['held_until' => '2026-10-30T04:00:00Z']);
});

test('only the mobile app\'s backend uses Vouchers, and only the Mini Program Backend reports orders', function () {
    consumerGet("members/{$this->member->id}/vouchers")->assertForbidden()->assertJson(['code' => 'vouchers_app_only']);
    consumerPost('vouchers/reservations', ['member_id' => $this->member->id])->assertForbidden()->assertJson(['code' => 'vouchers_app_only']);
    $this->deleteJson('/api/v1/consumer/vouchers/reservations/'.Str::uuid(), [], miniProgramHeaders())->assertForbidden()->assertJson(['code' => 'vouchers_app_only']);
    $this->getJson("/api/v1/members/{$this->member->id}/vouchers", posHeaders())->assertNotFound();

    appPost('events', ['events' => [miniProgramOrder()]])->assertForbidden()->assertJson(['code' => 'events_mini_program_only']);
});

test('an anonymised Member\'s Vouchers are let go', function () {
    $reservation = holdVoucher()->assertCreated()->json('reservation_id');
    CurrentTenant::run(3, fn () => app(AnonymiseMember::class)->handle($this->member, null, User::factory()->create(['tenant_id' => 3])));

    expect(voucherHolds())->toBe([[$this->order, 'released']]);
    appGet("members/{$this->member->id}/vouchers")->assertNotFound()->assertJson(['code' => 'member_not_found']);
    appDelete("vouchers/reservations/{$reservation}")->assertOk();
});
