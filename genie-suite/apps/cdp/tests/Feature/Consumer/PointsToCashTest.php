<?php

use App\Customer\Members\Member;
use App\Customer\Orders\PosOrder;
use App\Customer\Reservations\Reservation;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    fakeGeniePos();
    // 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
    enableLoyalty(['points_to_cash' => true]);
    $this->member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60123456789', 'first_name' => 'Mei']);
    // RM1,000 at the till earns 1,000 points, and makes Mei Silver.
    deliver(paid($this->member, 100000, ['pos_order_id' => 'ORD-1']));
    // Spending takes no code: the customer signed in with one (ADR-031).
    $this->otp = fakeOtpSender();
    // Mei's mini program order, whose bill the mini program's backend says is RM21.90 before tax.
    $this->order = (string) Str::uuid();
});

/**
 * Hold the points on Mei's order, or as the body says.
 *
 * @param  array<string, mixed>  $body
 */
function holdFor(int $points, array $body = [], ?string $idempotencyKey = null): TestResponse
{
    return holdPointsOnOrder(['member_id' => test()->member->id, 'order_id' => test()->order, 'outlet_id' => 'OUT-12', 'amount_due' => 2190, 'points' => $points, ...$body], $idempotencyKey);
}

/**
 * @return list<array{int, string}> [points, status], most points first
 */
function heldOn(string $orderId): array
{
    return CurrentTenant::run(3, fn (): array => Reservation::query()->where('pos_order_id', $orderId)->orderByDesc('points')->get()
        ->map(fn (Reservation $reservation): array => [$reservation->points, $reservation->status->value])->all());
}

test('a Member\'s points are held on the mini program\'s order in one call, with no code, and the completed order spends them', function () {
    $reservation = holdFor(1000)->assertCreated()->assertJson([
        'member_id' => $this->member->id,
        'order_id' => $this->order,
        'points' => 1000,
        'discount' => 1000,
        'currency' => 'MYR',
        'status' => 'held',
        'held_until' => '2026-10-27T06:00:00Z',
    ])->json('reservation_id');
    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertJson(['points_held' => 1000, 'points_available' => 0]);
    expect($this->otp->sent)->toBe([]);

    // The mini program's backend took RM10 off its bill, and collected RM12.60.
    deliverFromMiniProgram(miniProgramOrder([
        'pos_order_id' => $this->order,
        'member' => ['member_id' => $this->member->id],
        'totals' => ['gross' => 2320, 'collected' => 1260, 'currency' => 'MYR'],
        'reservations' => [$reservation],
    ]));

    // As a Silver Member, RM12.60 earns 15.
    expect(ledger($this->member))->toBe([['earn', 1000, 1000, 'ORD-1'], ['redeem', -1000, 0, $this->order], ['earn', 15, 15, $this->order]])
        ->and(heldOn($this->order))->toBe([[1000, 'confirmed']])
        ->and(CurrentTenant::run(3, fn () => PosOrder::query()->where('pos_order_id', $this->order)->sole()->only('channel', 'collected')))->toBe(['channel' => 'mini_program', 'collected' => 1260]);
});

test('a retried hold replays, and holds the points once', function () {
    $first = holdFor(500, idempotencyKey: 'hold-1')->assertCreated()->json('reservation_id');

    holdFor(500, idempotencyKey: 'hold-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('reservation_id', $first);
    expect(heldOn($this->order))->toBe([[500, 'held']]);
});

test('points are held for two hours, or until the time asked, up to three days ahead', function () {
    holdFor(500, ['order_id' => (string) Str::uuid()])->assertJsonPath('held_until', '2026-10-27T06:00:00Z');

    // A Pickup paid at the counter tomorrow evening.
    holdFor(500, ['hold_until' => '2026-10-28T14:00:00Z'])->assertCreated()->assertJsonPath('held_until', '2026-10-28T14:00:00Z');

    foreach (['2026-10-30T04:00:01Z', '2026-10-27T03:59:00Z'] as $until) {
        holdFor(500, ['order_id' => (string) Str::uuid(), 'hold_until' => $until])->assertStatus(400)->assertJsonPath('code', 'invalid_request');
    }
});

test('the spend follows the programme\'s rules against the amount due, and nothing is held when it cannot be made', function (array $settings, int $points, int $status, string $code) {
    enableLoyalty(['points_to_cash' => true, ...$settings]);

    holdFor($points)->assertStatus($status)->assertJsonPath('code', $code);

    expect(heldOn($this->order))->toBe([]);
})->with([
    'not whole units' => [[], 150, 422, 'points_not_whole_units'],
    'below the minimum' => [['minimum_units' => 3], 200, 422, 'points_below_minimum'],
    // RM30 off a RM21.90 bill.
    'more than the amount due' => [[], 3000, 422, 'discount_exceeds_amount_due'],
    'more than the Member has' => [[], 1100, 409, 'insufficient_points'],
]);

test('points-to-cash needs a Member of the Tenant, and loyalty and points-to-cash on', function () {
    holdFor(500, ['member_id' => CurrentTenant::run(4, fn () => Member::factory()->create(['tenant_id' => 4]))->id])->assertNotFound()->assertJsonPath('code', 'member_not_found');

    enableLoyalty(['points_to_cash' => false]);
    holdFor(500)->assertStatus(409)->assertJsonPath('code', 'points_to_cash_off');

    enableLoyalty(['enabled' => false, 'points_to_cash' => true]);
    holdFor(500)->assertStatus(409)->assertJsonPath('code', 'loyalty_not_enabled');

    expect(heldOn($this->order))->toBe([]);
});

test('holding another amount replaces the points held on the order, and releasing them frees them', function () {
    holdFor(1000)->assertCreated();

    // The 1,000 points held on the order count towards the new amount.
    $reservation = holdFor(500)->assertCreated()->assertJson(['points' => 500, 'discount' => 500])->json('reservation_id');

    releasePoints($reservation)->assertOk()->assertJson(['reservation_id' => $reservation, 'status' => 'released']);
    releasePoints($reservation)->assertOk()->assertJsonPath('status', 'released');

    expect(heldOn($this->order))->toBe([[1000, 'released'], [500, 'released']]);
    posGet('members/lookup', ['phone' => '+60123456789', 'outlet_id' => 'OUT-12'])->assertJson(['points_held' => 0, 'points_available' => 1000]);
});

test('a new amount that cannot be held leaves the points held on the order as they were', function () {
    holdFor(500)->assertCreated();

    holdFor(1100)->assertStatus(409)->assertJson(['code' => 'insufficient_points', 'points_available' => 1000]);

    expect(heldOn($this->order))->toBe([[500, 'held']]);
});

test('points held on one order cannot be spent on another', function () {
    holdFor(1000)->assertCreated();

    holdFor(500, ['order_id' => (string) Str::uuid()])->assertStatus(409)->assertJson(['code' => 'insufficient_points', 'points_available' => 0]);
});

test('no points are held on an order the mini program reported completed, and points spent cannot be released', function () {
    $reservation = holdFor(500)->json('reservation_id');
    deliverFromMiniProgram(miniProgramOrder(['pos_order_id' => $this->order, 'member' => ['member_id' => $this->member->id], 'reservations' => [$reservation]]));

    holdFor(500)->assertStatus(409)->assertJsonPath('code', 'order_completed');
    releasePoints($reservation)->assertStatus(409)->assertJsonPath('code', 'reservation_spent');
    releasePoints((string) Str::uuid())->assertNotFound()->assertJsonPath('code', 'reservation_not_found');
});

test('a hold that lapses frees the points, and the completed order still spends them, late', function () {
    $reservation = holdFor(1000)->json('reservation_id');
    CurrentTenant::run(3, fn () => Reservation::query()->update(['expires_at' => now()]));

    $this->artisan('reservations:expire')->expectsOutputToContain('Expired 1 reservation.');
    expect(heldOn($this->order))->toBe([[1000, 'expired']]);

    deliverFromMiniProgram(miniProgramOrder(['pos_order_id' => $this->order, 'member' => ['member_id' => $this->member->id], 'reservations' => [$reservation]]));

    expect(heldOn($this->order))->toBe([[1000, 'confirmed']])
        ->and(CurrentTenant::run(3, fn () => Reservation::query()->sole()->confirmed_late))->toBeTrue();
});

test('points-to-cash sends no code, and needs no device', function () {
    expect(consumerPost('points/otp', ['member_id' => $this->member->id])->status())->toBeIn([404, 405]);

    // consumerPost sends no Genie-Device-Id.
    consumerPost('points/reservations', ['member_id' => $this->member->id, 'order_id' => $this->order, 'outlet_id' => 'OUT-12', 'amount_due' => 2190, 'points' => 100])->assertCreated();
});

test('a hold that breaks the contract is 400 with what is wrong', function (array $change, string $field) {
    $response = holdFor(100, $change)->assertStatus(400)->assertJson(['code' => 'invalid_request']);

    expect($response->json('errors'))->toHaveKey($field);
})->with([
    'no Member' => [['member_id' => null], 'member_id'],
    'an order ID that is not a UUID' => [['order_id' => 'ORD-9'], 'order_id'],
    'no amount due' => [['amount_due' => null], 'amount_due'],
    'no outlet' => [['outlet_id' => null], 'outlet_id'],
    'no points' => [['points' => null], 'points'],
]);
