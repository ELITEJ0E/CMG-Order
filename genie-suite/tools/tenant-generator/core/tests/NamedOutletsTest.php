<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Reader;

// An Archetype whose outlets are a list of stores rather than a count: kopitiam with three of them.

/** @param list<string> $outlets */
function namedOutletsWeek(array $outlets): string
{
    return generateTenant(archetype: Archetype::fromFile(namedOutletsKopitiam($outlets)));
}

/** @return array<string, list<string>> each Outlet's lines of orders.jsonl, by outlet_ref */
function orderLinesByOutlet(string $directory): array
{
    $lines = [];
    foreach (file("{$directory}/orders.jsonl") as $line) {
        $lines[json_decode($line, true)['outlet_ref']][] = $line;
    }

    return $lines;
}

it('writes the list\'s stores to outlets.jsonl, in its order', function (): void {
    $directory = namedOutletsWeek(threeOutlets());
    Reader::open($directory)->verify();
    $outlets = jsonl("{$directory}/outlets.jsonl");
    $address = static fn (string $key): array => array_column(array_column($outlets, 'address'), $key);

    expect(array_column($outlets, 'outlet_ref'))->toBe(['ot-001', 'ot-002', 'ot-003'])
        ->and(array_column($outlets, 'code'))->toBe(['140001', '140002', '140003'])
        ->and(array_column($outlets, 'name'))->toBe(['Suria KLCC', 'Gurney Plaza', 'KLIA Terminal 1'])
        ->and($address('city'))->toBe(['Kuala Lumpur', 'George Town', 'Sepang'])
        ->and($address('state'))->toBe(['Kuala Lumpur', 'Penang', 'Selangor'])
        ->and($address('postcode'))->toBe(['50088', '10250', '64000'])
        ->and($address('country'))->toBe(['MY', 'MY', 'MY']);
});

it('gives a store orders in proportion to its volume', function (): void {
    $orders = array_map(count(...), orderLinesByOutlet(namedOutletsWeek(threeOutlets('1.2', '0.6', '1.2'))));

    // Each day's count is within ±10% of its mean, so a week's ratio is near 2.
    expect($orders['ot-001'] / $orders['ot-002'])->toBeGreaterThan(1.8)->toBeLessThan(2.2);
});

it('changes no other store\'s orders when two stores\' volumes change', function (): void {
    $before = orderLinesByOutlet(namedOutletsWeek(threeOutlets('1.2', '0.6', '1.2')));
    $after = orderLinesByOutlet(namedOutletsWeek(threeOutlets('0.8', '1.0', '1.2')));

    expect($after['ot-003'])->toBe($before['ot-003'])
        ->and($after['ot-001'])->not->toBe($before['ot-001'])
        ->and($after['ot-002'])->not->toBe($before['ot-002']);
});
