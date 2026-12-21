<?php

declare(strict_types=1);

it('gives the same orders, customers among them, for a day whatever the period around it, so a period can slide', function (): void {
    $sevenDays = generateTenant(42, '2026-11-29', 7);  // 23–29 Nov
    $eightDays = generateTenant(42, '2026-11-30', 8);  // 23–30 Nov

    $shared = array_values(array_filter(
        file("{$eightDays}/orders.jsonl"),
        static fn (string $line): bool => ! str_contains($line, '"business_date":"2026-11-30"'),
    ));

    expect($shared)->toBe(file("{$sevenDays}/orders.jsonl"))
        ->and(count(file("{$eightDays}/orders.jsonl")))->toBeGreaterThan(count($shared))
        ->and(file_get_contents("{$eightDays}/outlets.jsonl"))->toBe(file_get_contents("{$sevenDays}/outlets.jsonl"))
        ->and(file_get_contents("{$eightDays}/menu_items.jsonl"))->toBe(file_get_contents("{$sevenDays}/menu_items.jsonl"))
        ->and(file_get_contents("{$eightDays}/customers.jsonl"))->toBe(file_get_contents("{$sevenDays}/customers.jsonl"))
        ->and(implode('', $shared))->toContain('"customer_ref":"cus-');

    // A day later with the same length, as `bin/demo-tenant up` regenerates a Demo anchored "today": the period slides
    // (24–30 Nov), the days it shares with the old files are byte-identical, and 30 Nov is the only new day.
    $slid = generateTenant(42, '2026-11-30', 7);
    $dated = static fn (string $directory, string $date): array => array_values(array_filter(
        file("{$directory}/orders.jsonl"),
        static fn (string $line): bool => str_contains($line, "\"business_date\":\"{$date}\""),
    ));
    $slidOrders = file("{$slid}/orders.jsonl");
    foreach (['2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29'] as $date) {
        expect($dated($slid, $date))->toBe($dated($sevenDays, $date))->not->toBe([]);
    }
    expect($dated($slid, '2026-11-23'))->toBe([])
        ->and($dated($slid, '2026-11-30'))->toBe($dated($eightDays, '2026-11-30'))
        ->and(count($slidOrders))->toBe(count(file("{$sevenDays}/orders.jsonl")) - count($dated($sevenDays, '2026-11-23')) + count($dated($slid, '2026-11-30')))
        ->and(file_get_contents("{$slid}/customers.jsonl"))->toBe(file_get_contents("{$sevenDays}/customers.jsonl"))
        ->and(file_get_contents("{$slid}/outlets.jsonl"))->toBe(file_get_contents("{$sevenDays}/outlets.jsonl"));
});
