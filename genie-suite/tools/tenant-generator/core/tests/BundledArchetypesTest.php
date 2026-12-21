<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Reader;
use Genie\TenantGenerator\Core\Generation\OrderTimes;

// Four weeks (2026-11-03 to 2026-11-30), seed 42, of every bundled Archetype: a new Archetype is covered here
// without a new test.

/**
 * The run's sums, streamed through the Reader so no Archetype's orders are held in memory.
 *
 * @return array{directory: string, archetype: Archetype, completed: int, collected: int, sold: array<string, true>, menu: list<string>, customers: list<string>, ordersByCustomer: array<string, int>, ordersByCustomerOutlet: array<string, int>, repeats: int, orders: int, ordersByHour: array<int, int>, channels: array<string, int>, orderTypes: array<string, int>, channelsByOrderType: array<string, array<string, int>>, platformCompleted: int, platformNamed: int, payments: array<string, array<string, int>>}
 */
function bundledFourWeeks(string $name): array
{
    static $cache = [];
    if (! isset($cache[$name])) {
        $archetype = Archetype::named($name);
        $directory = generateTenant(42, '2026-11-30', 28, $archetype);
        $run = ['directory' => $directory, 'archetype' => $archetype, 'completed' => 0, 'collected' => 0, 'sold' => [], 'menu' => [], 'customers' => [],
            'ordersByCustomer' => [], 'ordersByCustomerOutlet' => [], 'repeats' => 0, 'orders' => 0, 'ordersByHour' => [], 'channels' => [],
            'orderTypes' => [], 'channelsByOrderType' => [], 'platformCompleted' => 0, 'platformNamed' => 0, 'payments' => []];
        $timezone = new DateTimeZone($archetype->timezone());
        $customerDays = [];
        $reader = Reader::open($directory);
        foreach ($reader->orders() as $order) {
            $run['orders']++;
            $run['channels'][$order['channel']] = ($run['channels'][$order['channel']] ?? 0) + 1;
            $run['orderTypes'][$order['order_type']] = ($run['orderTypes'][$order['order_type']] ?? 0) + 1;
            $run['channelsByOrderType'][$order['order_type']][$order['channel']] = ($run['channelsByOrderType'][$order['order_type']][$order['channel']] ?? 0) + 1;
            if (in_array($order['channel'], Archetype::DELIVERY_PLATFORMS, true)) {
                $run['platformCompleted'] += $order['status'] === 'completed' ? 1 : 0;
                $run['platformNamed'] += $order['customer_ref'] === null ? 0 : 1;
            }
            // Hours from the trading day's midnight, so trading past midnight counts 24, 25, …
            $midnight = new DateTimeImmutable("{$order['business_date']} 00:00:00", $timezone);
            $hour = intdiv((new DateTimeImmutable($order['placed_at']))->getTimestamp() - $midnight->getTimestamp(), 3600);
            $run['ordersByHour'][$hour] = ($run['ordersByHour'][$hour] ?? 0) + 1;
            if ($order['status'] === 'completed') {
                $run['completed']++;
                $method = $order['payments'][0]['method'];
                $run['payments'][$order['order_type']][$method] = ($run['payments'][$order['order_type']][$method] ?? 0) + 1;
                $run['collected'] += $order['totals']['collected'];
                if ($order['customer_ref'] !== null) {
                    $ref = $order['customer_ref'];
                    $run['ordersByCustomer'][$ref] = ($run['ordersByCustomer'][$ref] ?? 0) + 1;
                    $run['ordersByCustomerOutlet']["{$ref} at {$order['outlet_ref']}"] = ($run['ordersByCustomerOutlet']["{$ref} at {$order['outlet_ref']}"] ?? 0) + 1;
                    $run['repeats'] += isset($customerDays["{$ref}|{$order['outlet_ref']}|{$order['business_date']}"]) ? 1 : 0;
                    $customerDays["{$ref}|{$order['outlet_ref']}|{$order['business_date']}"] = true;
                }
            }
            foreach ($order['lines'] as $line) {
                $run['sold'][$line['item_ref']] = true;
            }
        }
        foreach ($reader->menuItems() as $item) {
            $run['menu'][] = $item['item_ref'];
        }
        foreach ($reader->customers() as $customer) {
            $run['customers'][] = $customer['customer_ref'];
        }
        $cache[$name] = $run;
    }

    return $cache[$name];
}

it('passes verify', function (string $name): void {
    Reader::open(bundledFourWeeks($name)['directory'])->verify();

    expect(bundledFourWeeks($name)['completed'])->toBeGreaterThan(0);
})->with(Archetype::available());

it('collects a mean ticket within ±10% of average_ticket', function (string $name): void {
    ['completed' => $completed, 'collected' => $collected, 'archetype' => $archetype] = bundledFourWeeks($name);

    expect($collected / $completed)
        ->toBeGreaterThanOrEqual($archetype->averageTicket() * 0.9)
        ->toBeLessThanOrEqual($archetype->averageTicket() * 1.1);
})->with(Archetype::available());

it('collects per outlet-day within ±10% of monthly_revenue_per_outlet × 12 / 365', function (string $name): void {
    ['collected' => $collected, 'archetype' => $archetype] = bundledFourWeeks($name);
    $perOutletDay = $collected / ($archetype->outlets() * 28);
    $target = $archetype->monthlyRevenuePerOutlet() * 12 / 365;

    expect($perOutletDay)
        ->toBeGreaterThanOrEqual($target * 0.9)
        ->toBeLessThanOrEqual($target * 1.1);
})->with(Archetype::available());

it('sells every menu item at least once', function (string $name): void {
    ['sold' => $sold, 'menu' => $menu] = bundledFourWeeks($name);

    expect(array_keys($sold))->toEqualCanonicalizing($menu);
})->with(Archetype::available());

it('gives a customer to order_share of the completed orders not on a delivery platform, within ±0.03, and to none on one', function (string $name): void {
    ['completed' => $completed, 'platformCompleted' => $platform, 'platformNamed' => $platformNamed, 'ordersByCustomer' => $ordersByCustomer, 'archetype' => $archetype] = bundledFourWeeks($name);

    expect($platformNamed)->toBe(0)
        ->and(array_sum($ordersByCustomer) / ($completed - $platform))
        ->toBeGreaterThanOrEqual($archetype->customerOrderShare() - 0.03)
        ->toBeLessThanOrEqual($archetype->customerOrderShare() + 0.03);
})->with(Archetype::available());

it('has regulars: the top 10% of customers place at least 25% of customer orders', function (string $name): void {
    ['ordersByCustomer' => $ordersByCustomer, 'archetype' => $archetype] = bundledFourWeeks($name);
    rsort($ordersByCustomer);
    $top = array_slice($ordersByCustomer, 0, (int) ceil($archetype->customerCount() / 10));

    expect(array_sum($top) / array_sum($ordersByCustomer))->toBeGreaterThanOrEqual(0.25);
})->with(Archetype::available());

it('gives orders, voided ones too, only the channels its mix has above 0, each within ±0.02 of its share', function (string $name): void {
    ['channels' => $channels, 'orders' => $orders, 'archetype' => $archetype] = bundledFourWeeks($name);
    $mix = array_filter($archetype->channelMix(), static fn (float $share): bool => $share > 0);

    expect(array_keys($channels))->toEqualCanonicalizing(array_keys($mix));
    foreach ($mix as $channel => $share) {
        expect($channels[$channel] / $orders)->toBeGreaterThan($share - 0.02)->toBeLessThan($share + 0.02);
    }
})->with(Archetype::available());

it('gives orders, voided ones too, each order type within ±0.02 of its share, and each of its channels within ±0.02 of theirs', function (string $name): void {
    ['orderTypes' => $orderTypes, 'channelsByOrderType' => $channels, 'orders' => $orders, 'archetype' => $archetype] = bundledFourWeeks($name);

    expect(array_keys($orderTypes))->toEqualCanonicalizing(array_keys($archetype->orderTypeMix()));
    foreach ($archetype->orderTypeMix() as $orderType => $share) {
        $mix = array_filter($archetype->channelMixOf($orderType), static fn (float $share): bool => $share > 0);
        expect($orderTypes[$orderType] / $orders)->toEqualWithDelta($share, 0.02, $orderType)
            ->and(array_keys($channels[$orderType]))->toEqualCanonicalizing(array_keys($mix));
        foreach ($mix as $channel => $channelShare) {
            expect($channels[$orderType][$channel] / $orderTypes[$orderType])->toEqualWithDelta($channelShare, 0.02, "{$orderType} by {$channel}");
        }
    }
})->with(Archetype::available());

it('pays each order type by its own mix, each method within 4 standard deviations of its share', function (string $name): void {
    ['payments' => $payments, 'archetype' => $archetype] = bundledFourWeeks($name);

    foreach (array_keys($archetype->orderTypeMix()) as $orderType) {
        $mix = array_filter($archetype->paymentMixOf($orderType), static fn (float $share): bool => $share > 0);
        $paid = array_sum($payments[$orderType]);
        expect(array_keys($payments[$orderType]))->toEqualCanonicalizing(array_keys($mix));
        foreach ($mix as $method => $share) {
            expect(abs($payments[$orderType][$method] - $paid * $share))->toBeLessThanOrEqual(4 * sqrt($paid * $share * (1 - $share)), "{$orderType} by {$method}");
        }
    }
})->with(Archetype::available());

it('writes the Archetype\'s customers, and names only them on orders', function (string $name): void {
    ['customers' => $customers, 'ordersByCustomer' => $ordersByCustomer, 'archetype' => $archetype] = bundledFourWeeks($name);

    expect($customers)->toHaveCount($archetype->customerCount())
        ->and(array_diff(array_keys($ordersByCustomer), $customers))->toBe([]);
})->with(Archetype::available());

it('names a customer at most once per outlet-day', function (string $name): void {
    expect(bundledFourWeeks($name)['repeats'])->toBe(0);
})->with(Archetype::available());

it('has no customer ordering more than 20 times at one outlet in four weeks (5 a week)', function (string $name): void {
    expect(max(bundledFourWeeks($name)['ordersByCustomerOutlet']))->toBeLessThanOrEqual(20);
})->with(Archetype::available());

/**
 * The orders the intensity curve expects in each hour from the trading day's midnight, for $orders orders in all.
 *
 * @return array<int, float>
 */
function expectedByHour(Archetype $archetype, int $orders): array
{
    $byHour = [];
    for ($minute = $archetype->opensMinute(); $minute < $archetype->closesMinute(); $minute++) {
        $byHour[intdiv($minute, 60)] = ($byHour[intdiv($minute, 60)] ?? 0.0) + OrderTimes::intensity($archetype, $minute);
    }
    $total = array_sum($byHour);

    return array_map(static fn (float $intensity): float => $orders * $intensity / $total, $byHour);
}

it('places each trading hour\'s orders as its intensity curve predicts, within 4 standard deviations', function (string $name): void {
    ['archetype' => $archetype, 'orders' => $orders, 'ordersByHour' => $ordersByHour] = bundledFourWeeks($name);
    $expected = expectedByHour($archetype, $orders);
    ksort($ordersByHour);

    expect(array_keys($ordersByHour))->toBe(array_keys($expected));
    foreach ($expected as $hour => $count) {
        expect(abs($ordersByHour[$hour] - $count))->toBeLessThanOrEqual(4 * sqrt($count), "hour {$hour}: {$ordersByHour[$hour]} orders, the curve expects ".round($count));
    }
})->with(Archetype::available());

// A peak on the shoulder of a bigger one (the kopitiam's 08:45 breakfast, the cafe's 15:30 tea) can sit below the
// mean hour by the Archetype's own curve, so only the peaks the curve puts above the mean hour are held to it.
it('has more orders in the hour holding each peak than in the trading day\'s mean hour', function (string $name): void {
    ['archetype' => $archetype, 'orders' => $orders, 'ordersByHour' => $ordersByHour] = bundledFourWeeks($name);
    $expected = expectedByHour($archetype, $orders);
    $meanHour = $orders / (($archetype->closesMinute() - $archetype->opensMinute()) / 60);

    $held = 0;
    foreach ($archetype->peaks() as $peak) {
        $hour = intdiv($peak->atMinute, 60);
        if ($expected[$hour] > $meanHour) {
            expect($ordersByHour[$hour])->toBeGreaterThan($meanHour, "the peak at {$hour}:xx");
            $held++;
        }
    }
    expect($held)->toBeGreaterThanOrEqual(2);
})->with(Archetype::available());
