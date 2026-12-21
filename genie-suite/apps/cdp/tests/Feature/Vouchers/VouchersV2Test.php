<?php

use App\Customer\Loyalty\PointEntry;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Orders\PaymentMethod;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderPayment;
use App\Customer\Pos\PosEventStatus;
use App\Customer\Reservations\Reservation;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Validity;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherCapReached;
use App\Customer\Vouchers\VoucherSettings;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| Vouchers v2 (ADR-041): discount and cash vouchers, statuses, caps, validity from the issue, menu items, payments,
| the Tenant's Voucher settings and the birthday month.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
    $this->order = (string) Str::uuid();
});

/**
 * @param  array<string, mixed>  $body
 */
function holdVoucherV2(Voucher $voucher, array $body = []): TestResponse
{
    return appPost('vouchers/reservations', [
        'member_id' => test()->member->id,
        'voucher_id' => $voucher->id,
        'order_id' => test()->order,
        'outlet_id' => 'OUT-12',
        'order_type' => 'pickup',
        'amount_due' => 2190,
        ...$body,
    ]);
}

/**
 * Issue as an Automation run does: up to the Voucher's cap.
 *
 * @return array<string, mixed>
 */
function issueVoucherUpToCap(Voucher $voucher, string $name, Member ...$members): array
{
    static $run = 1000;

    return CurrentTenant::run(3, fn (): array => app(VoucherWallets::class)->issue(
        $voucher->id,
        array_map(fn (Member $member): string => $member->id, $members),
        IssueSource::automationRun(++$run, $name),
        true,
    ));
}

test('staff create a cash voucher: an amount only, no discount terms, and it is live once created (ADR-041 §3)', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', [
        'name' => 'RM10 cash', 'kind' => 'cash', 'amount' => 1000, 'discount_type' => 'percent', 'percent' => 10, 'min_spend' => 5000,
        'menu_item_ids' => ['ITM-1'], 'validity' => 'fixed', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30',
        'cap_total' => 500, 'cap_per_member' => 2, 'distribution' => 'catalogue', 'order_types' => ['dine_in', 'pickup', 'delivery'],
    ])->assertSessionHasNoErrors();

    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->sole());
    expect($voucher->terms()->toArray())->toMatchArray([
        'kind' => 'cash', 'discount_type' => null, 'amount' => 1000, 'percent' => null, 'max_discount' => null, 'min_spend' => 0, 'menu_item_ids' => null,
    ])->and([$voucher->status, $voucher->cap_total, $voucher->cap_per_member])->toBe([VoucherStatus::Active, 500, 2]);

    $this->post('/vouchers', ['name' => 'No value', 'kind' => 'cash', 'validity' => 'fixed', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30'])
        ->assertSessionHasErrors('amount');
    $this->post('/vouchers', ['name' => 'Bad days', 'kind' => 'discount', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'validity' => 'days', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30'])
        ->assertSessionHasErrors('validity_days');
});

test('a Voucher created in a tab an Automation builder opened comes back to the builder as its done card, live (W8)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $handoff = ['from' => 'automation', 'field' => 'voucher', 'tab' => 'Txyz9'];

    $saved = $this->post('/vouchers', [
        'name' => 'RM10 cash', 'kind' => 'cash', 'amount' => 1000, 'validity' => 'fixed', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'handoff' => $handoff,
        'distribution' => 'catalogue', 'order_types' => ['dine_in', 'pickup', 'delivery'],
    ]);
    $voucher = CurrentTenant::run(3, fn () => Voucher::query()->sole());
    $done = '/vouchers/create?'.http_build_query([...$handoff, 'made' => $voucher->id]);

    $saved->assertRedirect($done);
    expect($voucher->status)->toBe(VoucherStatus::Active);
    $this->get($done)->assertInertia(fn ($page) => $page->component('Handoff/Done')
        ->where('made', ['kind' => 'voucher', 'id' => $voucher->id, 'name' => 'RM10 cash', ...$handoff]));
});

test('Save as Draft in a tab a Campaign builder opened stays in the builder; Create from the draft then comes back as the done card (W8)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $handoff = ['from' => 'campaign', 'field' => 'voucher', 'tab' => 'Tabc1'];

    $saved = $this->post('/vouchers/drafts', ['name' => 'RM10 cash', 'kind' => 'cash', 'handoff' => $handoff, 'step' => 2]);
    $draft = CurrentTenant::run(3, fn () => Voucher::query()->sole());

    $saved->assertRedirect('/vouchers/'.$draft->id.'/edit?'.http_build_query($handoff));
    expect([$draft->status, $draft->draft_step])->toBe([VoucherStatus::Draft, 2]);

    $this->put("/vouchers/{$draft->id}", [
        'name' => 'RM10 cash', 'kind' => 'cash', 'amount' => 1000, 'validity' => 'fixed', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'handoff' => $handoff,
        'distribution' => 'catalogue', 'order_types' => ['dine_in', 'pickup', 'delivery'],
    ])->assertRedirect('/vouchers/create?'.http_build_query([...$handoff, 'made' => $draft->id]));
    expect(CurrentTenant::run(3, fn () => $draft->fresh()->status))->toBe(VoucherStatus::Active);
});

test('a draft is never issued; once created, paused stops new copies but copies held stay usable; ended is final', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher(['status' => 'draft']);

    expect(fn () => issueVoucher($voucher, $this->member))->toThrow(CannotIssueVoucher::class, 'That Voucher is still a draft.');

    // Create Voucher from the draft.
    $this->put("/vouchers/{$voucher->id}", [
        'name' => 'RM5 off', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'valid_from' => '2026-01-01', 'valid_until' => '2026-12-31', 'distribution' => 'catalogue', 'order_types' => ['dine_in', 'pickup', 'delivery'],
    ])->assertSessionHas('status', 'Voucher RM5 off created; send it in a campaign or set it as a reward.');
    issueVoucher($voucher, $this->member);

    $this->post("/vouchers/{$voucher->id}/pause")->assertSessionHasNoErrors();
    expect(fn () => issueVoucher($voucher, $this->member))->toThrow(CannotIssueVoucher::class, 'That Voucher is paused.');
    // The copy Mei holds can still be used.
    holdVoucherV2($voucher)->assertCreated();

    $this->post("/vouchers/{$voucher->id}/resume")->assertSessionHasNoErrors();
    $this->post("/vouchers/{$voucher->id}/end")->assertSessionHasNoErrors();
    $this->post("/vouchers/{$voucher->id}/resume")->assertSessionHasErrors('status');
    expect(CurrentTenant::run(3, fn () => $voucher->fresh()->status))->toBe(VoucherStatus::Ended);
    appGet("members/{$this->member->id}/vouchers")->assertJsonCount(0, 'data');
});

test('a Campaign issue over the total cap is refused whole; Members at their per-Member limit are left out and counted', function () {
    $voucher = makeVoucher(['cap_total' => 3, 'cap_per_member' => 1]);
    $others = Member::factory()->count(3)->create(['tenant_id' => 3]);

    expect(fn () => issueVoucher($voucher, $this->member, ...$others))
        ->toThrow(CannotIssueVoucher::class, 'Only 3 copies of that Voucher are left under its cap, and 4 Members would get one.');

    $first = issueVoucher($voucher, $this->member);
    $second = issueVoucher($voucher, $this->member, $others[0]);

    expect([$first['issued'], $second['issued'], $second['at_limit'], $second['skipped']])->toBe([1, 1, 1, [$this->member->id]])
        ->and(CurrentTenant::run(3, fn () => $voucher->fresh()->copiesLeft()))->toBe(1);
});

test('an Automation issues while copies are left, skips the rest, sends them no message, and alerts the Tenant once a day', function () {
    Mail::fake();
    CurrentTenant::run(3, fn () => app(VoucherSettings::class)->save(false, false, ['ops@hungryhouse.test'], 1));
    $voucher = makeVoucher(['cap_total' => 2]);
    $members = Member::factory()->count(3)->create(['tenant_id' => 3])->sortBy('id')->values();

    $issue = issueVoucherUpToCap($voucher, 'Birthday month', ...$members);
    issueVoucherUpToCap($voucher, 'Birthday month', $this->member);

    expect([$issue['issued'], $issue['capped'], count($issue['skipped'])])->toBe([2, 1, 1])
        ->and($issue['skipped'])->toBe([$members[2]->id]);
    Mail::assertSent(VoucherCapReached::class, fn (VoucherCapReached $mail) => $mail->hasTo('ops@hungryhouse.test') && $mail->skipped === 1 && $mail->automationName === 'Birthday month');
    Mail::assertSentCount(1);
});

test('a Reward whose Voucher is sold out shows as sold out and cannot be exchanged; a Member at their limit cannot exchange', function () {
    enableLoyalty();
    $voucher = makeVoucher(['cap_total' => 1, 'cap_per_member' => 1]);
    $reward = CurrentTenant::run(3, fn () => Reward::query()->create(['voucher_id' => $voucher->id, 'name' => 'RM5 off', 'points' => 1, 'active' => true, 'created_by' => 1]));
    deliver(paid($this->member, 10000));

    appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->member->id])->assertCreated();
    appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->member->id])->assertStatus(409)->assertJson(['code' => 'reward_sold_out']);
    appGet('rewards', ['member_id' => $this->member->id])->assertJsonPath('data.0.sold_out', true);

    CurrentTenant::run(3, fn () => $voucher->forceFill(['cap_total' => null])->save());
    appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->member->id])->assertStatus(409)->assertJson(['code' => 'voucher_limit_reached']);
});

test('a validity counted from the issue gives each copy its own days: N days, or to the end of the month', function () {
    $days = makeVoucher(['validity' => 'days', 'validity_days' => 7]);
    $month = makeVoucher(['validity' => 'month_end']);
    issueVoucher($days, $this->member);
    issueVoucher($month, $this->member);

    expect([copyOf($days, $this->member)->expires_on->toDateString(), copyOf($month, $this->member)->expires_on->toDateString()])
        ->toBe(['2026-11-02', '2026-10-31']);

    $this->travelTo('2026-11-01T04:00:00Z');
    $wallet = appGet("members/{$this->member->id}/vouchers")->assertOk();
    expect(collect($wallet->json('data'))->pluck('voucher_id')->all())->toBe([$days->id])
        ->and($wallet->json('data.0.valid_until'))->toBe('2026-11-02');
});

test('a cash voucher pays what is left after tax; several pay one order with a discount; the order keeps its payments', function () {
    enableLoyalty();
    $discount = makeVoucher();
    $cash = makeVoucher(['name' => 'RM10 cash', 'kind' => 'cash', 'discount_type' => null, 'amount' => 1000]);
    issueVoucher($discount, $this->member);
    issueVoucher($cash, $this->member);
    issueVoucher($cash, $this->member);

    $off = holdVoucherV2($discount)->assertCreated()->assertJson(['kind' => 'discount', 'discount' => 500])->json('reservation_id');
    // After the discount, service charge and tax, RM18.40 is left: the first copy pays RM10, the second RM8.40.
    $first = holdVoucherV2($cash, ['amount_due' => 1840])->assertCreated()->assertJson(['kind' => 'cash', 'discount' => 1000])->json('reservation_id');
    $second = holdVoucherV2($cash, ['amount_due' => 840])->assertCreated()->assertJson(['kind' => 'cash', 'discount' => 840])->json('reservation_id');
    holdVoucherV2($cash, ['amount_due' => 0])->assertStatus(409)->assertJson(['code' => 'voucher_all_held_on_order']);

    deliver(paid($this->member, 1840, [
        'pos_order_id' => $this->order, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => [$off, $first, $second],
        'payments' => [['method' => 'cash_voucher', 'amount' => 1000, 'reservation_id' => $first], ['method' => 'cash_voucher', 'amount' => 840, 'reservation_id' => $second]],
    ]));

    CurrentTenant::run(3, function () use ($first, $second) {
        $order = PosOrder::query()->sole();
        expect($order->cash_voucher_paid)->toBe(1840)
            ->and(PosOrderPayment::query()->orderBy('position')->get()->map(fn (PosOrderPayment $payment): array => [$payment->method, $payment->amount, $payment->reservation_id])->all())
            ->toBe([[PaymentMethod::CashVoucher, 1000, $first], [PaymentMethod::CashVoucher, 840, $second]])
            ->and(MemberVoucher::query()->where('status', 'used')->count())->toBe(3)
            // What cash vouchers paid earns nothing by default.
            ->and(PointEntry::query()->where('kind', 'earn')->count())->toBe(0);
    });
});

test('a cash voucher payment fails its order unless it names a cash voucher reservation the order lists', function (string $case) {
    $discount = makeVoucher();
    $cash = makeVoucher(['name' => 'RM10 cash', 'kind' => 'cash', 'discount_type' => null, 'amount' => 1000]);
    issueVoucher($discount, $this->member);
    issueVoucher($cash, $this->member);
    $off = holdVoucherV2($discount)->assertCreated()->json('reservation_id');
    $pays = holdVoucherV2($cash, ['amount_due' => 1840])->assertCreated()->json('reservation_id');

    [$reservations, $named] = match ($case) {
        'not listed' => [[$off], $pays],
        'a discount' => [[$off], $off],
    };
    deliver($event = paid($this->member, 1840, [
        'pos_order_id' => $this->order, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => $reservations,
        'payments' => [['method' => 'cash_voucher', 'amount' => 1000, 'reservation_id' => $named]],
    ]));

    expect(storedEvent($event)->only(['status', 'failure']))->toBe(['status' => PosEventStatus::Failed, 'failure' => 'payment_not_a_cash_voucher'])
        ->and(CurrentTenant::run(3, fn () => PosOrder::query()->count()))->toBe(0);
})->with(['not listed', 'a discount']);

test('what cash vouchers paid earns points when the Tenant says so', function () {
    enableLoyalty();
    CurrentTenant::run(3, fn () => app(VoucherSettings::class)->save(false, true, [], 1));
    $cash = makeVoucher(['name' => 'RM10 cash', 'kind' => 'cash', 'discount_type' => null, 'amount' => 1000]);
    issueVoucher($cash, $this->member);
    $hold = holdVoucherV2($cash, ['amount_due' => 3000])->assertCreated()->json('reservation_id');

    deliver(paid($this->member, 3000, ['pos_order_id' => $this->order, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => [$hold]]));

    expect(CurrentTenant::run(3, fn () => (int) PointEntry::query()->where('kind', 'earn')->sum('points')))->toBe(30);
});

test('a discount on menu items comes off their lines only; an order without them, or with a promotion when not allowed, cannot use it', function () {
    $items = makeVoucher(['name' => '50% off drinks', 'discount_type' => 'percent', 'amount' => null, 'percent' => 50, 'menu_item_ids' => ['DRINK-1', 'DRINK-2']]);
    issueVoucher($items, $this->member);
    $lines = [['line_id' => 'L1', 'item_id' => 'FOOD-1', 'net' => 1500], ['line_id' => 'L2', 'item_id' => 'DRINK-1', 'net' => 690]];

    holdVoucherV2($items)->assertStatus(422)->assertJson(['code' => 'lines_required']);
    holdVoucherV2($items, ['lines' => [['line_id' => 'L1', 'item_id' => 'FOOD-1', 'net' => 2190]]])->assertStatus(422)->assertJson(['reason' => 'no_eligible_items']);
    holdVoucherV2($items, ['lines' => $lines, 'promotion_discount' => 200])->assertStatus(422)->assertJson(['reason' => 'not_with_promotions']);
    // It answers what comes off each of their lines.
    holdVoucherV2($items, ['lines' => $lines])->assertCreated()->assertJson(['discount' => 345, 'lines' => [['line_id' => 'L2', 'discount' => 345]]]);

    CurrentTenant::run(3, fn () => app(VoucherSettings::class)->save(true, false, [], 1));
    holdVoucherV2($items, ['lines' => $lines, 'promotion_discount' => 200])->assertCreated();
});

/**
 * A line-level Voucher of Mei's (V13a): no discount of its own, its deal in its columns.
 *
 * @param  array<string, mixed>  $attributes
 */
function lineVoucher(array $attributes): Voucher
{
    $voucher = makeVoucher(['discount_type' => null, 'amount' => null, ...$attributes]);
    issueVoucher($voucher, test()->member);

    return $voucher;
}

/**
 * An order line as the app sends it: its net is its units at their price unless said.
 *
 * @return array{line_id: string, item_id: string, qty: int, unit_price: int, net: int}
 */
function appLine(string $lineId, string $itemId, int $qty, int $unitPrice, ?int $net = null): array
{
    return ['line_id' => $lineId, 'item_id' => $itemId, 'qty' => $qty, 'unit_price' => $unitPrice, 'net' => $net ?? $qty * $unitPrice];
}

/**
 * Hold the Voucher on these lines, the amount due their nets unless said.
 *
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $body
 */
function holdOnLines(Voucher $voucher, array $lines, array $body = []): TestResponse
{
    return holdVoucherV2($voucher, ['lines' => $lines, 'amount_due' => array_sum(array_column($lines, 'net')), ...$body]);
}

test('a line-level Voucher needs every line\'s qty and unit price: without them the hold is refused, saying so', function () {
    $voucher = lineVoucher(['name' => 'Latte B1F1', 'kind' => 'buy_1_free_1', 'deal_item_ids' => ['LATTE']]);

    holdVoucherV2($voucher)->assertStatus(422)->assertJson(['code' => 'lines_required'])
        ->assertJsonPath('detail', 'The Voucher is worked out on the order\'s lines: send `lines`, each with its `line_id`, `qty` and `unit_price`.');
    holdVoucherV2($voucher, ['lines' => [['line_id' => 'L1', 'item_id' => 'LATTE', 'net' => 2400], appLine('L2', 'LATTE', 1, 1200)]])
        ->assertStatus(422)->assertJson(['code' => 'lines_required']);
    holdVoucherV2($voucher, ['lines' => [['line_id' => 'L1', 'item_id' => 'LATTE', 'qty' => 2, 'net' => 2400]]])
        ->assertStatus(422)->assertJson(['code' => 'lines_required']);
});

test('Buy 1 Free 1: the cheaper of two units comes off its line, once per use; too few, none, or a promotion when not allowed is refused', function () {
    $voucher = lineVoucher(['name' => 'Latte B1F1', 'kind' => 'buy_1_free_1', 'deal_item_ids' => ['LATTE']]);

    holdOnLines($voucher, [appLine('L1', 'FRIES', 2, 500)])->assertStatus(422)->assertJson(['reason' => 'no_eligible_items']);
    holdOnLines($voucher, [appLine('L1', 'LATTE', 1, 1200)])->assertStatus(422)->assertJson(['reason' => 'not_enough_items']);
    holdOnLines($voucher, [appLine('L1', 'LATTE', 1, 1200)], ['promotion_discount' => 100])->assertStatus(422)->assertJson(['reason' => 'not_enough_items']);
    holdOnLines($voucher, [appLine('L1', 'LATTE', 2, 1200)], ['promotion_discount' => 100])->assertStatus(422)->assertJson(['reason' => 'not_with_promotions']);

    holdOnLines($voucher, [appLine('L1', 'LATTE', 1, 1200), appLine('L2', 'LATTE', 3, 1000), appLine('L3', 'FRIES', 1, 600)])->assertCreated()
        ->assertJson(['kind' => 'buy_1_free_1', 'discount' => 1000, 'lines' => [['line_id' => 'L2', 'discount' => 1000]]]);
    // The hold keeps the units it took too, the dearest lattes bought (V14); the app hears only what comes off.
    expect(CurrentTenant::run(3, fn () => Reservation::query()->where('status', 'held')->sole()->lines))
        ->toEqual([['line_id' => 'L1', 'discount' => 0, 'units' => 1, 'worth' => 1200], ['line_id' => 'L2', 'discount' => 1000, 'units' => 1, 'worth' => 1000]]);

    // A promotion that took RM6 off three lattes leaves each worth RM10.
    holdOnLines($voucher, [appLine('L1', 'LATTE', 3, 1200, 3000)])->assertCreated()->assertJson(['discount' => 1000, 'lines' => [['line_id' => 'L1', 'discount' => 1000]]]);
});

test('Buy X Get Y: the cheapest units got come off, free or at 50% rounded down to the sen; both items must be on the order', function () {
    $free = lineVoucher(['name' => 'Burgers and fries', 'kind' => 'buy_x_get_y', 'deal_item_ids' => ['BURGER'], 'buy_qty' => 2, 'get_item_id' => 'FRIES', 'get_qty' => 1]);
    $half = lineVoucher(['name' => 'Half-price fries', 'kind' => 'buy_x_get_y', 'deal_item_ids' => ['BURGER'], 'buy_qty' => 2, 'get_item_id' => 'FRIES', 'get_qty' => 1, 'get_percent' => 50]);

    holdOnLines($free, [appLine('L1', 'COLA', 1, 300)])->assertStatus(422)->assertJson(['reason' => 'no_eligible_items']);
    holdOnLines($free, [appLine('L1', 'BURGER', 2, 1500)])->assertStatus(422)->assertJson(['reason' => 'not_enough_items']);
    holdOnLines($free, [appLine('L1', 'BURGER', 1, 1500), appLine('L2', 'FRIES', 1, 600)])->assertStatus(422)->assertJson(['reason' => 'not_enough_items']);
    holdOnLines($free, [appLine('L1', 'BURGER', 2, 1500), appLine('L2', 'FRIES', 1, 600), appLine('L3', 'FRIES', 1, 500)])->assertCreated()
        ->assertJson(['discount' => 500, 'lines' => [['line_id' => 'L3', 'discount' => 500]]]);
    holdOnLines($half, [appLine('L1', 'BURGER', 2, 1500), appLine('L2', 'FRIES', 1, 599)])->assertCreated()
        ->assertJson(['discount' => 299, 'lines' => [['line_id' => 'L2', 'discount' => 299]]]);
});

test('Free item: its cheapest unit comes off; the minimum subtotal leaves that unit out; an item not on the order is refused', function () {
    $voucher = lineVoucher(['name' => 'Free tea', 'kind' => 'free_item', 'deal_item_ids' => ['TEA'], 'min_spend' => 3000]);

    // RM32 due, RM28 without the free tea: below RM30.
    holdOnLines($voucher, [appLine('L1', 'MEAL', 1, 2800), appLine('L2', 'TEA', 1, 400)])->assertStatus(422)->assertJson(['reason' => 'min_spend_not_met']);
    holdOnLines($voucher, [appLine('L1', 'MEAL', 1, 3500)])->assertStatus(422)->assertJson(['reason' => 'no_eligible_items']);
    holdOnLines($voucher, [appLine('L1', 'MEAL', 1, 3000), appLine('L2', 'TEA', 2, 400), appLine('L3', 'TEA', 1, 350)])->assertCreated()
        ->assertJson(['discount' => 350, 'lines' => [['line_id' => 'L3', 'discount' => 350]]]);
});

test('Member price: the dearest unit at the member price; one that would take nothing off is refused', function () {
    $voucher = lineVoucher(['name' => 'Combo RM9.90', 'kind' => 'member_price', 'deal_item_ids' => ['COMBO'], 'deal_price' => 990]);
    $dear = lineVoucher(['name' => 'Combo RM15', 'kind' => 'member_price', 'deal_item_ids' => ['COMBO'], 'deal_price' => 1500]);

    holdOnLines($voucher, [appLine('L1', 'COMBO', 1, 1290), appLine('L2', 'COMBO', 1, 1490)])->assertCreated()
        ->assertJson(['discount' => 500, 'lines' => [['line_id' => 'L2', 'discount' => 500]]]);
    holdOnLines($dear, [appLine('L1', 'COMBO', 2, 1290)])->assertStatus(422)->assertJson(['reason' => 'nothing_off']);
    holdOnLines($voucher, [appLine('L1', 'FRIES', 1, 500)])->assertStatus(422)->assertJson(['reason' => 'no_eligible_items']);
});

test('Bundle: one unit of each item for the price, spread over their lines by value, adding up to its discount', function () {
    $voucher = lineVoucher(['name' => 'Combo and drink RM15', 'kind' => 'bundle', 'deal_item_ids' => ['COMBO', 'DRINK'], 'deal_price' => 1500]);

    holdOnLines($voucher, [appLine('L1', 'COMBO', 1, 1290)])->assertStatus(422)->assertJson(['reason' => 'not_enough_items']);
    holdOnLines($voucher, [appLine('L1', 'FRIES', 1, 500)])->assertStatus(422)->assertJson(['reason' => 'no_eligible_items']);
    holdOnLines($voucher, [appLine('L1', 'COMBO', 1, 1000), appLine('L2', 'DRINK', 1, 400)])->assertStatus(422)->assertJson(['reason' => 'nothing_off']);

    // RM18.80 usually: RM3.80 off, RM2.61 off the combo's line and RM1.19 off the drink's.
    $lines = holdOnLines($voucher, [appLine('L1', 'COMBO', 1, 1290), appLine('L2', 'FRIES', 1, 500), appLine('L3', 'DRINK', 2, 590)])->assertCreated()
        ->assertJson(['discount' => 380, 'lines' => [['line_id' => 'L1', 'discount' => 261], ['line_id' => 'L3', 'discount' => 119]]])->json('lines');
    expect(array_sum(array_column($lines, 'discount')))->toBe(380);

    // At most the amount due, spread again.
    holdOnLines($voucher, [appLine('L1', 'COMBO', 1, 1290), appLine('L2', 'DRINK', 1, 590)], ['amount_due' => 300])->assertCreated()
        ->assertJson(['discount' => 300, 'lines' => [['line_id' => 'L1', 'discount' => 206], ['line_id' => 'L2', 'discount' => 94]]]);
});

test('staff set the Voucher settings', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/vouchers/settings')->assertInertia(fn ($page) => $page->component('Vouchers/Settings')
        ->where('settings', ['with_promotions' => false, 'points_on_cash_vouchers' => false, 'alert_emails' => []]));
    $this->put('/vouchers/settings', ['with_promotions' => true, 'points_on_cash_vouchers' => false, 'alert_emails' => ['ops@hungryhouse.test', ' ', 'not-an-email']])
        ->assertSessionHasErrors('alert_emails.1');
    $this->put('/vouchers/settings', ['with_promotions' => true, 'points_on_cash_vouchers' => true, 'alert_emails' => ['ops@hungryhouse.test', '']])
        ->assertSessionHasNoErrors();

    expect(CurrentTenant::run(3, fn () => app(VoucherSettings::class)->get()))
        ->toBe(['with_promotions' => true, 'points_on_cash_vouchers' => true, 'alert_emails' => ['ops@hungryhouse.test']]);
});

test('a Voucher setting saves on its own, the others kept, back to the page with no flash: it toasts itself (PV-42)', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->put('/vouchers/settings', ['with_promotions' => true, 'points_on_cash_vouchers' => true, 'alert_emails' => ['ops@hungryhouse.test']]);

    $this->from('/vouchers/settings')->put('/vouchers/settings', ['with_promotions' => false])
        ->assertRedirect('/vouchers/settings')->assertSessionMissing('status');
    $this->put('/vouchers/settings', ['alert_emails' => ['ops@hungryhouse.test', 'kitchen@hungryhouse.test', ' ']])->assertSessionHasNoErrors();
    $this->put('/vouchers/settings', ['points_on_cash_vouchers' => 'maybe'])->assertSessionHasErrors('points_on_cash_vouchers');

    expect(CurrentTenant::run(3, fn () => app(VoucherSettings::class)->get()))
        ->toBe(['with_promotions' => false, 'points_on_cash_vouchers' => true, 'alert_emails' => ['ops@hungryhouse.test', 'kitchen@hungryhouse.test']]);
});

test('a month-end copy lasts to the later of the issue month and the occasion month; Days and Fixed ignore the occasion (B2)', function () {
    $from = CarbonImmutable::parse('2026-01-01');
    $until = CarbonImmutable::parse('2026-12-31');
    $issued = CarbonImmutable::parse('2026-10-29');
    $days = fn (Validity $validity, ?string $occasion) => array_map(fn ($day) => $day->toDateString(), $validity->copyDays($from, $until, 7, $issued, $occasion === null ? null : CarbonImmutable::parse($occasion)));

    expect($days(Validity::MonthEnd, null))->toBe(['2026-10-29', '2026-10-31'])
        ->and($days(Validity::MonthEnd, '2026-11-05'))->toBe(['2026-10-29', '2026-11-30'])
        ->and($days(Validity::MonthEnd, '2026-10-30'))->toBe(['2026-10-29', '2026-10-31'])
        ->and($days(Validity::MonthEnd, '2026-09-30'))->toBe(['2026-10-29', '2026-10-31'])
        ->and($days(Validity::MonthEnd, '2027-01-03'))->toBe(['2026-10-29', '2027-01-31'])
        ->and($days(Validity::MonthEnd, '2025-11-05'))->toBe(['2026-10-29', '2026-10-31'])
        ->and($days(Validity::Days, '2026-11-05'))->toBe(['2026-10-29', '2026-11-04'])
        ->and($days(Validity::Fixed, '2026-11-05'))->toBe(['2026-01-01', '2026-12-31']);
});
