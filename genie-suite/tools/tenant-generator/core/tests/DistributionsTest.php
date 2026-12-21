<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;

// Four weeks of kopitiam (2026-11-03 to 2026-11-30), for several seeds so no result rests on one seed's luck.
dataset('four weeks', function (): array {
    $runs = [];
    foreach ([1, 42, 2026] as $seed) {
        $runs["seed {$seed}"] = [$seed];
    }

    return $runs;
});

/** @return array{orders: list<array>, archetype: Archetype} */
function fourWeeks(int $seed): array
{
    static $cache = [];

    return $cache[$seed] ??= [
        'orders' => jsonl(generateTenant($seed, '2026-11-30', 28).'/orders.jsonl'),
        'archetype' => Archetype::named('kopitiam'),
    ];
}

it('places at least 45% of orders in the lunch (12:00–14:00) and dinner (18:30–20:30) peaks', function (int $seed): void {
    $orders = fourWeeks($seed)['orders'];
    $inPeaks = array_filter($orders, static function (array $order): bool {
        $time = substr($order['placed_at'], 11, 5);

        return ($time >= '12:00' && $time < '14:00') || ($time >= '18:30' && $time < '20:30');
    });

    expect(count($inPeaks) / count($orders))->toBeGreaterThanOrEqual(0.45);
})->with('four weeks');

it('has more orders on a Saturday than on a Monday to Wednesday', function (int $seed): void {
    $perDay = array_count_values(array_column(fourWeeks($seed)['orders'], 'business_date'));
    $saturdays = $mondayToWednesday = [];
    foreach ($perDay as $date => $count) {
        $weekday = (new DateTimeImmutable($date))->format('D');
        if ($weekday === 'Sat') {
            $saturdays[] = $count;
        } elseif (in_array($weekday, ['Mon', 'Tue', 'Wed'], true)) {
            $mondayToWednesday[] = $count;
        }
    }

    expect($saturdays)->toHaveCount(4)
        ->and($mondayToWednesday)->toHaveCount(12)
        ->and(array_sum($saturdays) / 4)->toBeGreaterThan(array_sum($mondayToWednesday) / 12);
})->with('four weeks');

it('sells its top 3 items on at least 40% of lines, and at least 16 of its 20 items', function (int $seed): void {
    $lines = [];
    foreach (fourWeeks($seed)['orders'] as $order) {
        foreach ($order['lines'] as $line) {
            $lines[] = $line['item_ref'];
        }
    }
    $perItem = array_count_values($lines);
    arsort($perItem);

    expect(array_sum(array_slice($perItem, 0, 3)) / count($lines))->toBeGreaterThanOrEqual(0.40)
        ->and(count($perItem))->toBeGreaterThanOrEqual(16);
})->with('four weeks');

it('collects a mean ticket within ±10% of average_ticket', function (int $seed): void {
    ['orders' => $orders, 'archetype' => $archetype] = fourWeeks($seed);
    $collected = array_column(array_column(array_filter($orders, static fn (array $o): bool => $o['status'] === 'completed'), 'totals'), 'collected');

    expect(array_sum($collected) / count($collected))
        ->toBeGreaterThanOrEqual($archetype->averageTicket() * 0.9)
        ->toBeLessThanOrEqual($archetype->averageTicket() * 1.1);
})->with('four weeks');

it('collects a mean monthly revenue within ±10% of monthly_revenue_per_outlet', function (int $seed): void {
    ['orders' => $orders, 'archetype' => $archetype] = fourWeeks($seed);
    $collected = 0;
    foreach ($orders as $order) {
        $collected += $order['status'] === 'completed' ? $order['totals']['collected'] : 0;
    }
    $monthly = $collected / 28 * 365 / 12;

    expect($monthly)
        ->toBeGreaterThanOrEqual($archetype->monthlyRevenuePerOutlet() * 0.9)
        ->toBeLessThanOrEqual($archetype->monthlyRevenuePerOutlet() * 1.1);
})->with('four weeks');
