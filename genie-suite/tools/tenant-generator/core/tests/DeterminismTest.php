<?php

declare(strict_types=1);

it('writes byte-identical files when run twice with the same input', function (): void {
    $first = generateTenant(7, '2026-11-30', 7);
    $second = generateTenant(7, '2026-11-30', 7);

    foreach (['manifest.json', 'outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'orders.jsonl', 'expected.json'] as $file) {
        expect(file_get_contents("{$second}/{$file}"))->toBe(file_get_contents("{$first}/{$file}"), $file);
    }
});

it('writes a different Tenant for a different seed', function (): void {
    expect(hash_file('sha256', generateTenant(1).'/orders.jsonl'))
        ->not->toBe(hash_file('sha256', generateTenant(2).'/orders.jsonl'));
});

it('writes every file as UTF-8 JSON with "\n" line endings and a final newline, and no floats', function (): void {
    $directory = generateTenant();

    foreach (['manifest.json', 'outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'orders.jsonl', 'expected.json'] as $file) {
        $contents = file_get_contents("{$directory}/{$file}");
        expect(mb_check_encoding($contents, 'UTF-8'))->toBeTrue()
            ->and($contents)->toEndWith("\n")
            ->and($contents)->not->toContain("\r");
    }
    foreach (['outlets.jsonl', 'menu_items.jsonl', 'customers.jsonl', 'orders.jsonl'] as $file) {
        foreach (file("{$directory}/{$file}", FILE_IGNORE_NEW_LINES) as $line) {
            expect($line)->toStartWith('{')->not->toContain('\\/');
            $decoded = json_decode($line, true);
            array_walk_recursive($decoded, function (mixed $value) use ($file): void {
                expect($value)->not->toBeFloat("a float in {$file}");
            });
        }
    }
});
