<?php

use App\Customer\Orders\PaymentMethod;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderPayment;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Order Payments (POS contract v0.8): how an order was paid, kept as sent on its latest completion. A cash voucher's
| payment names its reservation (v0.9): VouchersV2Test holds one.
*/

beforeEach(function () {
    fakeGeniePos();
    Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

/**
 * @return list<array<string, mixed>>
 */
function keptPayments(string $posOrderId = 'ORD-1'): array
{
    return CurrentTenant::run(3, fn (): array => PosOrder::query()->where('pos_order_id', $posOrderId)->sole()->payments
        ->map(fn (PosOrderPayment $payment): array => [...$payment->only(['position', 'provider', 'amount']), 'method' => $payment->method])
        ->all());
}

test('an order keeps its payments in the order sent, with their methods, providers and amounts', function () {
    deliver(orderCompleted(['payments' => [
        ['method' => 'ewallet', 'provider' => 'TNG eWallet', 'amount' => 2000],
        ['method' => 'card', 'provider' => 'VISA', 'amount' => 800],
        ['method' => 'cash', 'amount' => 380],
    ]]));

    expect(keptPayments())->toBe([
        ['position' => 1, 'provider' => 'TNG eWallet', 'amount' => 2000, 'method' => PaymentMethod::Ewallet],
        ['position' => 2, 'provider' => 'VISA', 'amount' => 800, 'method' => PaymentMethod::Card],
        ['position' => 3, 'provider' => null, 'amount' => 380, 'method' => PaymentMethod::Cash],
    ]);
});

test('every listed method but a cash voucher is taken without a reservation, and a blank provider is kept as none', function (string $method) {
    deliver(orderCompleted(['payments' => [['method' => $method, 'provider' => '  ', 'amount' => 3180]]]));

    expect(keptPayments())->toBe([['position' => 1, 'provider' => null, 'amount' => 3180, 'method' => PaymentMethod::from($method)]]);
})->with(array_column(array_filter(PaymentMethod::cases(), fn (PaymentMethod $method): bool => $method !== PaymentMethod::CashVoucher), 'value'));

test('an order sent without payments keeps none', function () {
    deliver(orderCompleted());

    expect(keptPayments())->toBe([]);
});

test('a newer version replaces the payments, and the earlier ones stay in its event', function () {
    deliver($first = orderCompleted(['payments' => [['method' => 'cash', 'amount' => 3180]]]));
    deliver(orderCompleted(['order_version' => 2, 'payments' => [['method' => 'duitnow', 'provider' => 'Maybank', 'amount' => 3180]]]));

    expect(keptPayments())->toBe([['position' => 1, 'provider' => 'Maybank', 'amount' => 3180, 'method' => PaymentMethod::DuitNow]])
        ->and(storedEvent($first)->data()['payments'])->toEqual([['method' => 'cash', 'amount' => 3180]])
        // The warehouse keeps every payment it loaded, so each names its version (CDP v1.1 gaps W6).
        ->and(CurrentTenant::run(3, fn (): array => PosOrderPayment::query()->pluck('order_version')->all()))->toBe([2]);

    deliver(orderCompleted(['order_version' => 3]));

    expect(keptPayments())->toBe([]);
});

test('an older version leaves the payments alone', function () {
    deliver(orderCompleted(['order_version' => 2, 'payments' => [['method' => 'card', 'provider' => 'VISA', 'amount' => 3180]]]));
    deliver(orderCompleted(['payments' => [['method' => 'cash', 'amount' => 3180]]]));

    expect(keptPayments())->toBe([['position' => 1, 'provider' => 'VISA', 'amount' => 3180, 'method' => PaymentMethod::Card]]);
});

test('payments are recorded as sent, whether or not they add up to what the order collected', function () {
    deliver(orderCompleted(['payments' => [['method' => 'loyalty', 'amount' => 500], ['method' => 'cash', 'amount' => 3180]]]));

    expect(array_sum(array_column(keptPayments(), 'amount')))->toBe(3680);
});

test('a payment with a method not listed, or no amount, rejects the order', function (array $payment, string $field) {
    $result = posPost('events', ['events' => [orderCompleted(['payments' => [$payment]])]])->assertStatus(202)->json('results.0');

    expect($result)->toMatchArray(['status' => 'rejected', 'code' => 'schema_invalid'])
        ->and($result['errors'])->toHaveKey($field)
        ->and(CurrentTenant::run(3, fn () => PosOrder::query()->count()))->toBe(0);
})->with([
    'a method not listed' => [['method' => 'bnpl', 'amount' => 3180], '/data/payments/0/method'],
    'no amount' => [['method' => 'cash'], '/data/payments/0'],
    'a negative amount' => [['method' => 'cash', 'amount' => -1], '/data/payments/0/amount'],
    'a cash voucher without its reservation' => [['method' => 'cash_voucher', 'amount' => 1000], '/data/payments/0'],
    'a reservation on another method' => [['method' => 'card', 'amount' => 1000, 'reservation_id' => '5b0e1c2d-0000-4000-8000-000000000000'], '/data/payments/0'],
]);

test('the mini program reports its orders\' payments too', function () {
    $order = miniProgramOrder(['payments' => [['method' => 'ewallet', 'provider' => 'GrabPay', 'amount' => 3180]]]);

    deliverFromMiniProgram($order);

    expect(keptPayments($order['data']['pos_order_id']))->toBe([['position' => 1, 'provider' => 'GrabPay', 'amount' => 3180, 'method' => PaymentMethod::Ewallet]]);
});
