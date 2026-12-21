<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Generation\GenerationFailed;
use Genie\TenantGenerator\Core\Generation\Pricing;

// Checked here independently of Reader::verify(), from the plan's rules, then verify() itself.
it('keeps every order invariant, and expected.json equals the sums of orders.jsonl', function (): void {
    $directory = generateTenant(42, '2026-11-30', 7);
    $items = array_column(jsonl("{$directory}/menu_items.jsonl"), 'price', 'item_ref');
    $joinedOn = array_column(jsonl("{$directory}/customers.jsonl"), 'joined_on', 'customer_ref');
    $orders = jsonl("{$directory}/orders.jsonl");
    $sums = [];
    $previous = null;
    $sequence = 0;

    expect($orders)->not->toBeEmpty();
    foreach ($orders as $order) {
        $placed = new DateTimeImmutable($order['placed_at']);
        $completed = new DateTimeImmutable($order['completed_at']);
        $key = "{$order['outlet_ref']}|{$order['business_date']}";
        $sequence = $previous !== null && $previous[0] === $key ? $sequence + 1 : 1;
        expect($order['order_ref'])->toBe(sprintf('ord-%s-%s-%04d', $order['outlet_ref'], str_replace('-', '', $order['business_date']), $sequence))
            ->and($order['placed_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+08:00$/')
            ->and($order['business_date'])->toBe($placed->format('Y-m-d'))
            ->and($placed->format('H:i'))->toBeGreaterThanOrEqual('08:00')->toBeLessThan('22:00')
            ->and($order['channel'])->toBeIn(Archetype::CHANNELS);
        if ($order['customer_ref'] !== null) {
            expect($order['status'])->toBe('completed')
                ->and($joinedOn)->toHaveKey($order['customer_ref'])
                ->and($order['business_date'] >= $joinedOn[$order['customer_ref']])->toBeTrue('ordered after joining');
        }
        if ($previous !== null) {
            expect([$order['outlet_ref'], $placed->getTimestamp()] >= [$previous[1], $previous[2]])->toBeTrue('in (outlet_ref, placed_at) order');
        }
        $previous = [$key, $order['outlet_ref'], $placed->getTimestamp()];

        $minutes = ($completed->getTimestamp() - $placed->getTimestamp()) / 60;
        [$fastest, $slowest] = $order['order_type'] === 'dine_in' ? [20, 55] : [5, 15];
        expect($minutes)->toBeGreaterThanOrEqual($fastest)->toBeLessThanOrEqual($slowest);

        $net = 0;
        foreach ($order['lines'] as $i => $line) {
            expect($line['line_ref'])->toBe((string) ($i + 1))
                ->and($line['unit_price'])->toBe($items[$line['item_ref']]['amount'])
                ->and($line['net'])->toBe($line['quantity'] * $line['unit_price'] - $line['discount']);
            $net += $line['net'];
        }
        $totals = $order['totals'];
        $serviceCharge = $order['order_type'] === 'dine_in' ? intdiv($totals['net'] * 10 + 50, 100) : 0;
        $tax = intdiv(($totals['net'] + $serviceCharge) * 6 + 50, 100);
        $cash = ($order['payments'][0]['method'] ?? null) === 'cash';
        $beforeRounding = $totals['net'] + $serviceCharge + $tax;
        expect($totals['net'])->toBe($net)
            ->and($totals['net'])->toBe($totals['gross'] - $totals['discount'])
            ->and($totals['service_charge'])->toBe($serviceCharge)
            ->and($totals['tax'])->toBe($tax)
            ->and($totals['rounding'])->toBe($cash ? Pricing::cashRounding($beforeRounding) : 0)
            ->and($totals['net'] + $totals['service_charge'] + $totals['tax'] + $totals['rounding'])->toBe($totals['collected']);
        if ($cash) {
            expect($totals['collected'] % 5)->toBe(0);
        }

        if ($order['status'] === 'voided') {
            expect($order['payments'])->toBe([]);
        } else {
            expect($order['status'])->toBe('completed')
                ->and(array_sum(array_column($order['payments'], 'amount')))->toBe($totals['collected']);
        }

        $sums[$key] ??= ['orders' => 0, 'voided' => 0, 'customer_orders' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0, 'service_charge' => 0, 'tax' => 0, 'rounding' => 0, 'collected' => 0];
        if ($order['status'] === 'voided') {
            $sums[$key]['voided']++;
        } else {
            $sums[$key]['orders']++;
            $sums[$key]['customer_orders'] += $order['customer_ref'] === null ? 0 : 1;
            foreach (['gross', 'discount', 'net', 'service_charge', 'tax', 'rounding', 'collected'] as $field) {
                $sums[$key][$field] += $totals[$field];
            }
        }
    }

    $expected = json_decode(file_get_contents("{$directory}/expected.json"), true);
    expect($expected['format_version'])->toBe('0.1')
        ->and(array_column($expected['days'], 'business_date'))
        ->toBe(['2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30']);
    foreach ($expected['days'] as $day) {
        $key = "{$day['outlet_ref']}|{$day['business_date']}";
        expect(array_keys($day))->toBe(['outlet_ref', 'business_date', 'orders', 'voided', 'customer_orders', 'gross', 'discount', 'net', 'service_charge', 'tax', 'rounding', 'collected', 'currency'])
            ->and(array_diff_key($day, array_flip(['outlet_ref', 'business_date', 'currency'])))->toBe($sums[$key])
            ->and($day['currency'])->toBe('MYR');
    }

    Reader::open($directory)->verify();
});

it('writes each object with the format\'s keys in order', function (): void {
    $directory = generateTenant();
    $outlet = jsonl("{$directory}/outlets.jsonl")[0];
    $item = jsonl("{$directory}/menu_items.jsonl")[0];
    $order = jsonl("{$directory}/orders.jsonl")[0];
    $customers = jsonl("{$directory}/customers.jsonl");

    expect(array_keys($outlet))->toBe(['outlet_ref', 'code', 'name', 'timezone', 'currency', 'opened_on', 'address', 'phone', 'trading_hours'])
        ->and(array_keys($outlet['address']))->toBe(['line1', 'city', 'state', 'postcode', 'country'])
        ->and($outlet['trading_hours'])->toBe([['days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], 'opens' => '08:00', 'closes' => '22:00']])
        ->and($outlet['phone'])->toMatch('/^\+603\d{8}$/')
        ->and(array_keys($item))->toBe(['item_ref', 'name', 'category', 'price', 'available_at'])
        ->and(array_keys($item['category']))->toBe(['category_ref', 'name'])
        ->and(array_keys($item['price']))->toBe(['amount', 'currency'])
        ->and($item['price']['amount'] % 10)->toBe(0)
        ->and(array_keys($customers[0]))->toBe(['customer_ref', 'name', 'phone', 'email', 'date_of_birth', 'joined_on'])
        ->and(array_column($customers, 'customer_ref'))->toBe(array_map(static fn (int $n): string => sprintf('cus-%04d', $n), range(1, 400)))
        ->and(count(array_unique(array_column($customers, 'phone'))))->toBe(400)
        ->and($customers[0]['phone'])->toMatch('/^\+601\d{8,9}$/')
        ->and(max(array_column($customers, 'joined_on')))->toBeLessThanOrEqual('2024-12-31')
        ->and(min(array_column($customers, 'joined_on')))->toBeGreaterThanOrEqual(jsonl("{$directory}/outlets.jsonl")[0]['opened_on'])
        ->and(count(array_unique(array_column($customers, 'email'))))->toBe(400)
        ->and($customers[0]['email'])->toMatch('/^[a-z0-9._]+@example\.(com|org|net)$/')
        ->and(min(array_column($customers, 'date_of_birth')))->toBeGreaterThanOrEqual('1960-01-01')
        ->and(max(array_column($customers, 'date_of_birth')))->toBeLessThanOrEqual('2008-12-31')
        ->and(array_keys($order))->toBe(['order_ref', 'outlet_ref', 'business_date', 'placed_at', 'completed_at', 'status', 'channel', 'order_type', 'customer_ref', 'lines', 'totals', 'payments'])
        ->and(array_keys($order['lines'][0]))->toBe(['line_ref', 'item_ref', 'quantity', 'unit_price', 'discount', 'net'])
        ->and(array_keys($order['totals']))->toBe(['currency', 'gross', 'discount', 'net', 'service_charge', 'tax', 'rounding', 'collected']);
});

it('rounds charges half up and cash to 5 sen by Malaysia\'s rule', function (int $amount, int $adjustment): void {
    expect(Pricing::cashRounding($amount))->toBe($adjustment)
        ->and(($amount + $adjustment) % 5)->toBe(0);
})->with([
    [1050, 0], [1051, -1], [1052, -2], [1053, 2], [1054, 1], [1055, 0], [1056, -1], [1057, -2], [1058, 2], [1059, 1],
]);

it('takes whole percents of an amount, rounding half up', function (int $amount, int $percent, int $result): void {
    expect(Pricing::percentOf($amount, $percent))->toBe($result);
})->with([
    [900, 10, 90], [990, 6, 59], [1025, 6, 62], [1024, 6, 61], [5, 10, 1], [4, 10, 0], [0, 6, 0],
]);

it('refuses a period that starts before customers have all joined', function (): void {
    expect(fn () => generateTenant(42, '2025-01-02', 3))
        ->toThrow(GenerationFailed::class, 'The period starts on 2024-12-31, but customers join up to 2024-12-31: start it on 2025-01-01 or later');

    Reader::open(generateTenant(42, '2025-01-02', 2))->verify();
});

it('numbers customers with more digits when the count needs them', function (): void {
    $directory = generateTenant(42, '2026-11-30', 1, Archetype::fromFile(editedArchetype('count: 400', 'count: 12000')));
    $customers = jsonl("{$directory}/customers.jsonl");

    expect($customers[0]['customer_ref'])->toBe('cus-00001')
        ->and($customers[11999]['customer_ref'])->toBe('cus-12000')
        ->and(count(array_unique(array_column($customers, 'phone'))))->toBe(12000)
        ->and(count(array_unique(array_column($customers, 'email'))))->toBe(12000);
});
