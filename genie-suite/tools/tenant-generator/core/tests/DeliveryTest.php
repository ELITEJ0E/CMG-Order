<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Reader;

// Delivery orders, on a kopitiam that has them (deliveryKopitiam): 28 days, seed 42.

/** @return array{directory: string, orders: list<array<string, mixed>>} */
function deliveryFourWeeks(): array
{
    static $run = null;
    if ($run === null) {
        $directory = generateTenant(42, '2026-11-30', 28, Archetype::fromFile(deliveryKopitiam()));
        $run = ['directory' => $directory, 'orders' => jsonl("{$directory}/orders.jsonl")];
    }

    return $run;
}

it('passes verify', function (): void {
    Reader::open(deliveryFourWeeks()['directory'])->verify();

    expect(array_values(array_unique(array_column(deliveryFourWeeks()['orders'], 'order_type'))))->toEqualCanonicalizing(['dine_in', 'takeaway', 'delivery']);
});

it('completes a delivery in 20 to 45 minutes, and charges it no service charge', function (): void {
    $deliveries = array_filter(deliveryFourWeeks()['orders'], static fn (array $order): bool => $order['order_type'] === 'delivery');

    expect($deliveries)->not->toBe([]);
    foreach ($deliveries as $order) {
        $seconds = (new DateTimeImmutable($order['completed_at']))->getTimestamp() - (new DateTimeImmutable($order['placed_at']))->getTimestamp();
        expect($seconds)->toBeGreaterThanOrEqual(20 * 60)->toBeLessThanOrEqual(45 * 60)
            ->and($order['totals']['service_charge'])->toBe(0);
    }
});

it('names no customer on a delivery platform\'s order, and one on order_share of the other completed orders', function (): void {
    $completed = array_filter(deliveryFourWeeks()['orders'], static fn (array $order): bool => $order['status'] === 'completed');
    $named = static fn (array $orders): int => count(array_filter(array_column($orders, 'customer_ref')));
    $platform = array_filter($completed, static fn (array $order): bool => in_array($order['channel'], Archetype::DELIVERY_PLATFORMS, true));
    $others = array_diff_key($completed, $platform);

    expect($platform)->not->toBe([])
        ->and($named($platform))->toBe(0)
        ->and($named($others) / count($others))->toEqualWithDelta(0.30, 0.03);
});

it('names a customer on a restaurant\'s own deliveries, which a platform does not take', function (): void {
    $path = deliveryKopitiam(['count: 400' => 'count: 4000', 'order_share: 0.30' => 'order_share: 1.0']);
    file_put_contents($path, str_replace('{ grabfood: 0.50, shopeefood: 0.30, foodpanda: 0.20 }', '{ app: 0.50, grabfood: 0.50 }', file_get_contents($path)));
    $deliveries = array_filter(
        jsonl(generateTenant(42, '2026-11-30', 7, Archetype::fromFile($path)).'/orders.jsonl'),
        static fn (array $order): bool => $order['order_type'] === 'delivery' && $order['status'] === 'completed',
    );
    $withCustomer = static fn (string $channel): array => array_unique(array_map(
        static fn (array $order): bool => $order['customer_ref'] !== null,
        array_filter($deliveries, static fn (array $order): bool => $order['channel'] === $channel),
    ));

    expect(array_values($withCustomer('app')))->toContain(true)
        ->and(array_values($withCustomer('grabfood')))->toBe([false]);
});

it('gives customers from a stream of their own: without them every other field is the same', function (): void {
    $withoutCustomers = static fn (array $orders): array => array_map(static fn (array $order): array => ['customer_ref' => null] + $order, $orders);
    $none = generateTenant(42, '2026-11-30', 28, Archetype::fromFile(deliveryKopitiam(['order_share: 0.30' => 'order_share: 0.0'])));

    expect(differingOrders($withoutCustomers(jsonl("{$none}/orders.jsonl")), $withoutCustomers(deliveryFourWeeks()['orders'])))->toBe([]);
});

it('pays each order type by its own mix, which changes nothing of an order but its payment and cash rounding', function (): void {
    $orders = jsonl(generateTenant(42, '2026-11-30', 28, Archetype::fromFile(deliveryKopitiam(ewalletDeliveries()))).'/orders.jsonl');
    $oneMix = deliveryFourWeeks()['orders'];
    $methods = static fn (array $orders, bool $delivery): array => array_values(array_unique(array_map(
        static fn (array $order): string => $order['payments'][0]['method'],
        array_filter($orders, static fn (array $order): bool => $order['status'] === 'completed' && ($order['order_type'] === 'delivery') === $delivery),
    )));
    // The one mix pays some deliveries in cash, so the two runs do differ.
    expect($methods($orders, true))->toBe(['ewallet'])
        ->and($methods($orders, false))->toEqualCanonicalizing(['card', 'ewallet', 'cash'])
        ->and($methods($oneMix, true))->toEqualCanonicalizing(['card', 'ewallet', 'cash']);

    // A method with no rival is drawn all the same: not drawing it would move every later draw of the day.
    $unpaid = static fn (array $orders): array => array_map(static function (array $order): array {
        unset($order['payments'], $order['totals']['rounding'], $order['totals']['collected']);

        return $order;
    }, $orders);
    expect(differingOrders($unpaid($orders), $unpaid($oneMix)))->toBe([]);
    foreach ($orders as $i => $order) {
        if ($order['order_type'] === 'delivery') {
            expect($order['totals']['rounding'])->toBe(0);
        } else {
            expect($order)->toBe($oneMix[$i]);
        }
    }
});

it('gives the same files for a payment mix written once or for each order type', function (): void {
    $mix = '{ card: 0.45, ewallet: 0.35, cash: 0.20 }';
    $once = generateTenant(42, '2026-11-30', 7);
    $byOrderType = generateTenant(42, '2026-11-30', 7, Archetype::fromFile(editedArchetype("payment_mix: {$mix}", "payment_mix: { dine_in: {$mix}, takeaway: {$mix} }")));

    foreach (['outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'orders.jsonl', 'expected.json'] as $file) {
        expect(file_get_contents("{$byOrderType}/{$file}"))->toBe(file_get_contents("{$once}/{$file}"));
    }
});
