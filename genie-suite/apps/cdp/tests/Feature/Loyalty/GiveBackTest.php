<?php

use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointLot;
use App\Customer\Loyalty\PointLotSpend;
use App\Customer\Members\Member;
use App\Customer\Reservations\Reservation;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-21T02:00:00Z');
    $this->member = Member::factory()->create(['tenant_id' => 3]);
});

afterEach(function () {
    // Every lot's points are what its spends took, less what they gave back, plus what remains (D7).
    expect(CurrentTenant::run(3, fn () => PointLot::query()->get()
        ->reject(fn (PointLot $lot): bool => $lot->points === $lot->remaining + (int) PointLotSpend::query()->where('point_lot_id', $lot->id)->sum('points'))
        ->count()))->toBe(0);
});

// Points are spent 10 at a time, for 10 sen, so the tests can spend small amounts.
const SPEND_IN_TENS = ['redemption_points' => 10, 'redemption_unit' => 10];

function balanceOf(Member $member): int
{
    return CurrentTenant::run(3, fn (): int => MemberPoints::query()->where('member_id', $member->id)->sole()->balance);
}

/**
 * The points the Member's give-backs posted, oldest first.
 *
 * @return list<int>
 */
function givenBack(Member $member): array
{
    return array_values(array_map(fn (array $row): int => $row[1], array_filter(ledger($member), fn (array $row): bool => $row[0] === 'given_back')));
}

/**
 * What remains in each of the Member's lots, by the order that earned it.
 *
 * @return array<string, int>
 */
function lotsByOrder(Member $member): array
{
    return CurrentTenant::run(3, fn () => PointLot::query()->where('member_id', $member->id)->orderBy('id')->pluck('remaining', 'pos_order_id')->all());
}

/**
 * The Member spends the points on the order, which collects the amount in cash, and returns the reservation's ID.
 *
 * @param  array<string, mixed>  $data
 */
function spendOn(Member $member, int $points, string $posOrderId, int $collected, array $data = []): string
{
    $id = holdPoints($member, $points, $posOrderId, $collected + 1000);
    deliver(paid($member, $collected, ['pos_order_id' => $posOrderId, 'reservations' => [$id], ...$data]));

    return $id;
}

function voided(string $posOrderId, int $version = 2): array
{
    return posEvent('OrderVoided', ['pos_order_id' => $posOrderId, 'order_version' => $version]);
}

function refunded(int $amount, string $posOrderId, int $version = 2): array
{
    return posEvent('OrderRefunded', ['pos_order_id' => $posOrderId, 'order_version' => $version, 'lines' => [['line_id' => '1', 'qty' => 1, 'amount' => $amount]], 'refund_total' => $amount]);
}

/**
 * The app's order using the Voucher reservation, as POS reports it.
 *
 * @return array<string, mixed>
 */
function appOrder(Member $member, string $orderId, string $reservation, int $version = 1, int $collected = 1690): array
{
    return paid($member, $collected, ['pos_order_id' => $orderId, 'order_version' => $version, 'channel' => 'app', 'order_type' => 'pickup', 'reservations' => [$reservation]]);
}

/**
 * Hold the Member's Voucher on the app's order.
 */
function holdCopy(Member $member, string $voucherId, string $orderId): string
{
    return appPost('vouchers/reservations', ['member_id' => $member->id, 'voucher_id' => $voucherId, 'order_id' => $orderId, 'outlet_id' => 'OUT-12', 'order_type' => 'pickup', 'amount_due' => 2190])
        ->assertCreated()->json('reservation_id');
}

/**
 * @return array{string, string|null}
 */
function copyNow(string $copyId): array
{
    $copy = CurrentTenant::run(3, fn (): MemberVoucher => MemberVoucher::query()->findOrFail($copyId));

    return [$copy->status->value, $copy->reservation_id];
}

function returnedAt(string $reservationId): ?string
{
    return CurrentTenant::run(3, fn () => Reservation::query()->findOrFail($reservationId)->returned_at?->toIso8601ZuluString());
}

test('a void gives back every point spent on the order, and a newer completion takes them again', function () {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 10000));
    spendOn($this->member, 40, 'ORD-2', 1600);

    deliver(voided('ORD-2'));

    expect(ledger($this->member))->toBe([
        ['earn', 100, 100, 'ORD-1'],
        ['redeem', -40, 60, 'ORD-2'],
        ['earn', 16, 76, 'ORD-2'],
        ['order_change', -16, 60, 'ORD-2'],
        ['given_back', 40, 100, 'ORD-2'],
    ])->and(lotsByOrder($this->member))->toBe(['ORD-1' => 100, 'ORD-2' => 0]);

    // Delivered again, it changes nothing.
    deliver(voided('ORD-2'));
    expect(count(ledger($this->member)))->toBe(5);

    deliver(paid($this->member, 1600, ['pos_order_id' => 'ORD-2', 'order_version' => 3]));

    expect(array_slice(ledger($this->member), 5))->toBe([['order_change', 16, 116, 'ORD-2'], ['given_back', -40, 76, 'ORD-2']])
        ->and(lotsByOrder($this->member))->toBe(['ORD-1' => 60, 'ORD-2' => 16]);
});

test('a partial refund gives back the same share of the points, rounded down; refunds in any order give back the same, and a full refund the rest', function (array $amounts) {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 10000));
    spendOn($this->member, 40, 'ORD-2', 1600);

    foreach ($amounts as $version => $amount) {
        deliver(refunded($amount, 'ORD-2', $version + 2));
    }

    // RM8 of RM16 refunded: half of the 40 points.
    expect(array_sum(givenBack($this->member)))->toBe(20);

    deliver(refunded(800, 'ORD-2', 9));

    expect(array_sum(givenBack($this->member)))->toBe(40)
        ->and(balanceOf($this->member))->toBe(100);
})->with([
    'RM3 then RM5' => [[300, 500]],
    'RM5 then RM3' => [[500, 300]],
]);

test('the first of two refunds gives back its share, rounded down', function () {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 10000));
    spendOn($this->member, 40, 'ORD-2', 1600);

    deliver(refunded(300, 'ORD-2'));
    deliver(refunded(500, 'ORD-2', 3));

    // 40 × 3 ÷ 16 = 7.5, then 40 × 8 ÷ 16 = 20 in all.
    expect(givenBack($this->member))->toBe([7, 13]);
});

test('points come back to the lots they were spent from, latest-expiring first; those past their day expire at once', function () {
    enableLoyalty(SPEND_IN_TENS, '2025-01-01T00:00:00Z');
    // ORD-OLD's points expire today; the nightly expiry has not run yet.
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-OLD', 'business_date' => '2025-10-21']));
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-NEW']));
    // The spend takes ORD-OLD's 50, then 30 of ORD-NEW's.
    spendOn($this->member, 80, 'ORD-3', 1000);
    expect(lotsByOrder($this->member))->toBe(['ORD-OLD' => 0, 'ORD-NEW' => 20, 'ORD-3' => 10]);

    deliver(refunded(500, 'ORD-3'));

    // Half the 80: ORD-NEW gets its 30 back first, then ORD-OLD 10, which expire with the give-back.
    expect(array_slice(ledger($this->member), -2))->toBe([['given_back', 40, 65, 'ORD-3'], ['expire', -10, 55, null]])
        ->and(lotsByOrder($this->member))->toBe(['ORD-OLD' => 0, 'ORD-NEW' => 50, 'ORD-3' => 5]);

    deliver(voided('ORD-3', 3));

    // The rest goes back to ORD-OLD alone, and expires.
    expect(array_slice(array_column(ledger($this->member), 1), -2))->toBe([40, -40])
        ->and(lotsByOrder($this->member))->toBe(['ORD-OLD' => 0, 'ORD-NEW' => 50, 'ORD-3' => 0])
        ->and(balanceOf($this->member))->toBe(50);
});

test('a give-back first pays back a negative balance, and the rest goes to the lot that expires last', function () {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 3000, ['pos_order_id' => 'ORD-A', 'business_date' => '2026-09-01']));
    deliver(paid($this->member, 10000, ['pos_order_id' => 'ORD-B']));
    // ORD-A's 30, then 70 of ORD-B's.
    spendOn($this->member, 100, 'ORD-2', 0);
    deliver(voided('ORD-B'));
    expect(balanceOf($this->member))->toBe(-70);

    deliver(voided('ORD-2'));

    expect(array_slice(ledger($this->member), -1))->toBe([['given_back', 100, 30, 'ORD-2']])
        ->and(lotsByOrder($this->member))->toBe(['ORD-A' => 0, 'ORD-B' => 30]);
});

test('points spent while the balance was below zero come back as a lot of the programme\'s term', function () {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 10000));
    $id = holdPoints($this->member, 100, 'ORD-2', 2000);
    deliver(voided('ORD-1'));
    // The late confirmation is recorded though nothing covers it (P3): the spend took from no lot.
    deliver(paid($this->member, 0, ['pos_order_id' => 'ORD-2', 'reservations' => [$id]]));
    expect(balanceOf($this->member))->toBe(-100);
    deliver(paid($this->member, 20000, ['pos_order_id' => 'ORD-3']));

    deliver(voided('ORD-2'));

    expect(balanceOf($this->member))->toBe(200)
        ->and(CurrentTenant::run(3, fn () => PointLot::query()->whereNull('pos_order_id')->sole()->only(['points', 'remaining'])))->toBe(['points' => 100, 'remaining' => 100])
        ->and(CurrentTenant::run(3, fn () => PointLot::query()->whereNull('pos_order_id')->sole()->expires_on->toDateString()))->toBe('2027-10-21');
});

test('a void or a full refund gives back the Voucher copy the order used; a partial refund does not', function () {
    $voucher = makeVoucher();
    issueVoucher($voucher, $this->member);
    $copy = copyOf($voucher, $this->member)->id;
    $order = (string) Str::uuid();
    $reservation = holdCopy($this->member, $voucher->id, $order);
    deliver(appOrder($this->member, $order, $reservation));

    deliver(refunded(1000, $order));
    expect(copyNow($copy))->toBe(['used', $reservation])
        ->and(returnedAt($reservation))->toBeNull();

    deliver(refunded(690, $order, 3));

    expect(copyNow($copy))->toBe(['unused', null])
        ->and(returnedAt($reservation))->toBe('2026-10-21T02:00:00Z');
    appGet("members/{$this->member->id}/vouchers")->assertOk()->assertJsonPath('data.0.copies', 1);
});

test('a newer completion uses the copy again, unless another order has used it since', function () {
    $voucher = makeVoucher();
    issueVoucher($voucher, $this->member);
    $copy = copyOf($voucher, $this->member)->id;
    [$first, $second] = [(string) Str::uuid(), (string) Str::uuid()];
    $held = holdCopy($this->member, $voucher->id, $first);
    deliver(appOrder($this->member, $first, $held));

    deliver(voided($first));
    expect(copyNow($copy))->toBe(['unused', null]);
    deliver(appOrder($this->member, $first, $held, version: 3));
    expect(copyNow($copy))->toBe(['used', $held])
        ->and(returnedAt($held))->toBeNull();

    deliver(voided($first, 4));
    $again = holdCopy($this->member, $voucher->id, $second);
    deliver(appOrder($this->member, $second, $again));
    deliver(appOrder($this->member, $first, $held, version: 5));

    // The second order keeps the copy; the first is credited all the same, as its discount was given (P3).
    expect(copyNow($copy))->toBe(['used', $again])
        ->and(returnedAt($held))->toBeNull();
});

test('an order that collected nothing gives its copy back only on a void', function () {
    $voucher = makeVoucher();
    issueVoucher($voucher, $this->member);
    $copy = copyOf($voucher, $this->member)->id;
    $order = (string) Str::uuid();
    $reservation = holdCopy($this->member, $voucher->id, $order);
    deliver(appOrder($this->member, $order, $reservation, collected: 0));

    expect(copyNow($copy))->toBe(['used', $reservation]);

    deliver(voided($order));

    expect(copyNow($copy))->toBe(['unused', null]);
});

test('points spent on a Reward stay spent when an order using its copy is voided; the copy comes back', function () {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 30000));
    $voucher = makeVoucher();
    $reward = CurrentTenant::run(3, fn (): Reward => Reward::query()->create(['voucher_id' => $voucher->id, 'name' => 'RM5 off', 'points' => 250, 'active' => true, 'created_by' => 1]));
    $copy = appPost("rewards/{$reward->id}/exchanges", ['member_id' => $this->member->id])->assertCreated()->json('member_voucher_id');
    $order = (string) Str::uuid();
    $reservation = holdCopy($this->member, $voucher->id, $order);
    deliver(appOrder($this->member, $order, $reservation));

    deliver(voided($order));

    expect(copyNow($copy))->toBe(['unused', null])
        ->and(givenBack($this->member))->toBe([])
        ->and(array_column(ledger($this->member), 0))->toBe(['earn', 'redeem', 'earn', 'order_change']);
});

test('the database refuses to change or delete a lot\'s spend', function () {
    enableLoyalty(SPEND_IN_TENS);
    deliver(paid($this->member, 10000));
    spendOn($this->member, 40, 'ORD-2', 1600);

    expect(fn () => CustomerDatabase::transaction(fn () => CustomerDatabase::connection()->table('point_lot_spends')->update(['points' => 1])))->toThrow(QueryException::class, 'never updated or deleted')
        ->and(fn () => CustomerDatabase::transaction(fn () => CustomerDatabase::connection()->table('point_lot_spends')->delete()))->toThrow(QueryException::class, 'never updated or deleted');
});

test('the migration rebuilds the spends of a ledger written before it, and leaves a Member whose replay disagrees without them', function () {
    enableLoyalty(SPEND_IN_TENS, '2025-01-01T00:00:00Z');
    $other = Member::factory()->create(['tenant_id' => 3]);
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-OLD', 'business_date' => '2025-11-01']));
    deliver(paid($this->member, 5000, ['pos_order_id' => 'ORD-NEW']));
    spendOn($this->member, 80, 'ORD-3', 1000);
    deliver(refunded(1000, 'ORD-NEW'));
    deliver(paid($other, 5000, ['pos_order_id' => 'ORD-9']));
    spendOn($other, 20, 'ORD-10', 0);
    $this->travelTo('2026-11-02T02:00:00Z');
    $this->artisan('loyalty:expire-points')->assertSuccessful();

    $written = fn () => CurrentTenant::run(3, fn () => PointLotSpend::query()->orderBy('point_entry_id')->orderBy('point_lot_id')->get()
        ->map(fn (PointLotSpend $spend): array => [$spend->point_entry_id, $spend->point_lot_id, $spend->points])->all());
    $before = $written();
    expect($before)->not->toBeEmpty();

    // The ledger as it stood before the slice: no spends, and the other Member's lot off by one.
    $connection = CustomerDatabase::connection();
    $connection->statement('alter table point_lot_spends disable trigger point_lot_spends_never_change');
    $connection->table('point_lot_spends')->delete();
    $connection->statement('alter table point_lot_spends enable trigger point_lot_spends_never_change');
    $connection->table('point_lots')->where('member_id', $other->id)->where('pos_order_id', 'ORD-9')->decrement('remaining');

    $migration = require database_path('migrations/customer/2026_11_07_000000_point_lot_spends_and_give_backs.php');
    // As the migrator runs it: on the migration's connection.
    $default = app('db')->getDefaultConnection();
    app('db')->setDefaultConnection($connection->getName());
    ob_start();
    (fn () => $this->replay())->call($migration);
    $output = (string) ob_get_clean();
    app('db')->setDefaultConnection($default);

    $mine = CurrentTenant::run(3, fn () => PointEntry::query()->where('member_id', $this->member->id)->pluck('id')->all());
    expect($written())->toBe(array_values(array_filter($before, fn (array $spend): bool => in_array($spend[0], $mine, true))))
        ->and(CurrentTenant::run(3, fn () => PointLotSpend::query()->where('inferred', false)->count()))->toBe(0)
        ->and($output)->toContain("3:{$other->id}");

    // Put the other Member's lot and spends back, so they add up again for the check after each test.
    $connection->table('point_lots')->where('member_id', $other->id)->where('pos_order_id', 'ORD-9')->increment('remaining');
    $connection->table('point_lot_spends')->insert(array_map(
        fn (array $spend): array => ['tenant_id' => 3, 'point_entry_id' => $spend[0], 'point_lot_id' => $spend[1], 'points' => $spend[2]],
        array_values(array_filter($before, fn (array $spend): bool => ! in_array($spend[0], $mine, true))),
    ));
});
