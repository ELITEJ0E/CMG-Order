<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Reader;

// The mamak trades around the clock from 06:00, so an order placed after midnight belongs to the previous trading day.

/** A week of the mamak, seed 42, to 2026-11-30 (its last trading day ends 2026-12-01 06:00). */
function mamakWeek(): string
{
    static $directory = null;

    return $directory ??= generateTenant(42, '2026-11-30', 7, Archetype::named('mamak'));
}

/** The order's placed_at local hour, 0–23. */
function placedHour(array $order): int
{
    return (int) substr($order['placed_at'], 11, 2);
}

it('writes the 24-hour trading day as opens 06:00, closes 06:00', function (): void {
    expect(jsonl(mamakWeek().'/outlets.jsonl')[0]['trading_hours'])
        ->toBe([['days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], 'opens' => '06:00', 'closes' => '06:00']]);
});

it('dates an order placed between 00:00 and 06:00 to the trading day before', function (): void {
    $afterMidnight = 0;
    foreach (jsonl(mamakWeek().'/orders.jsonl') as $order) {
        $placedDate = substr($order['placed_at'], 0, 10);
        if (placedHour($order) < 6) {
            $afterMidnight++;
            expect($order['business_date'])->toBe((new DateTimeImmutable($placedDate))->modify('-1 day')->format('Y-m-d'));
        } else {
            expect($order['business_date'])->toBe($placedDate);
        }
        expect($order['order_ref'])->toStartWith('ord-ot-001-'.str_replace('-', '', $order['business_date']).'-');
    }

    expect($afterMidnight)->toBeGreaterThan(0);
});

it('has more orders from 00:00 to 02:00 than from 03:00 to 05:00', function (): void {
    $hours = array_count_values(array_map(placedHour(...), jsonl(mamakWeek().'/orders.jsonl')));

    expect(($hours[0] ?? 0) + ($hours[1] ?? 0))->toBeGreaterThan(($hours[3] ?? 0) + ($hours[4] ?? 0));
});

it('rejects an after-midnight order dated to its calendar day, even with the hash updated', function (): void {
    $directory = generateTenant(42, '2026-11-30', 3, Archetype::named('mamak'));
    $moved = null;
    tamper($directory, 'orders.jsonl', static function (string $orders) use (&$moved): string {
        $lines = explode("\n", $orders);
        foreach ($lines as $i => $line) {
            $order = $line === '' ? null : json_decode($line, true);
            if ($order !== null && placedHour($order) < 6) {
                $moved = $order['order_ref'];
                $lines[$i] = str_replace(
                    '"business_date":"'.$order['business_date'].'"',
                    '"business_date":"'.substr($order['placed_at'], 0, 10).'"',
                    $line,
                );
                break;
            }
        }

        return implode("\n", $lines);
    }, rehash: true);

    try {
        Reader::open($directory)->verify();
        $this->fail('verify() passed');
    } catch (InvalidDemoTenant $e) {
        expect($moved)->not->toBeNull()
            ->and(implode("\n", $e->reasons()))->toContain("({$moved}): placed_at")
            ->and(implode("\n", $e->reasons()))->toContain("is outside ot-001's trading window for business_date")
            ->and(implode("\n", $e->reasons()))->not->toContain('sha256');
    }
});
