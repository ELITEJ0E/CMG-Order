<?php

declare(strict_types=1);

use App\Domain\Sync\CommandTypes;
use App\Einvoice\InvoiceKind;
use App\Einvoice\InvoiceStatus;
use Tests\Unit\Domain\Sync\SyncCases;

it('keeps the shared cases well formed: named once, a starting state, commands, and an expected order or an error', function (string $file) {
    $fixture = SyncCases::read($file);
    $names = array_column($fixture['cases'], 'name');

    expect($fixture['description'])->toBeString()->not->toBeEmpty()
        ->and($fixture['context'])->toBeArray()
        ->and(array_unique($names))->toHaveCount(count($fixture['cases']));

    foreach ($fixture['cases'] as $case) {
        expect($case)->toHaveKey('state')
            ->and($case['commands'])->not->toBeEmpty()
            ->and(array_key_exists('expected', $case) xor isset($case['error']))->toBeTrue("{$case['name']}: one of expected or error")
            ->and(! isset($case['problems']) || $case['error'] === 'invalid_command')->toBeTrue("{$case['name']}: problems go with invalid_command");
    }
})->with(SyncCases::FILES);

it('has no floats in the shared cases: amounts are sen and rates basis points', function (string $file) {
    $floats = [];
    $fixture = SyncCases::read($file);
    array_walk_recursive($fixture, function ($value, $key) use (&$floats) {
        if (is_float($value)) {
            $floats[] = "{$key}: {$value}";
        }
    });

    expect($floats)->toBe([]);
})->with(SyncCases::FILES);

it('holds every record a case starts from or expects to its schema', function (string $file) {
    $fixture = SyncCases::read($file);
    $schema = SyncCases::SCHEMAS[$fixture['record'] ?? 'order'];

    foreach ($fixture['cases'] as $case) {
        $records = [$case['state'], $case['expected'] ?? null];
        if (($fixture['record'] ?? null) === 'order_merge') {
            $records = [...array_values($case['state']), ...array_values($case['expected'] ?? [])];
        }

        foreach (array_filter($records) as $record) {
            expect(SyncCases::schemaErrors($record, $schema))->toBe([], $case['name']);
        }
    }
})->with(SyncCases::FILES);

/** Malformed commands a JSON Schema cannot tell: the server's checks beyond the schemas, which their descriptions name. */
const BEYOND_SCHEMA = [
    'two lines of one command have their own IDs',
    'cash received is at least the amount and its rounding',
    "the parts add up to the refund's total",
    'a line is named once, with its quantity',
    'a part paid back by card is not rounded',
    "a check's bill totals its amount",
    'each part is named once',
    'a line is shared once within a check, by its weight',
];

it('holds every command the reducer takes to the schemas, and refuses what the schemas refuse', function (string $file) {
    foreach (SyncCases::read($file)['cases'] as $case) {
        foreach ($case['commands'] as $index => $command) {
            $last = $index === count($case['commands']) - 1;
            $refusedAsMalformed = $last && ($case['error'] ?? null) === 'invalid_command' && ! in_array($case['name'], BEYOND_SCHEMA, true);
            $errors = [
                ...SyncCases::schemaErrors($command, 'envelope.schema.json'),
                ...(in_array($command['type'] ?? null, CommandTypes::names(), true) && is_array($command['payload'] ?? null)
                    ? SyncCases::schemaErrors($command['payload'], "commands/{$command['type']}.schema.json")
                    : []),
            ];

            if ($refusedAsMalformed) {
                expect($errors)->not->toBe([], "{$case['name']}: the schemas take a command the reducer refuses as malformed");
            } else {
                expect($errors)->toBe([], "{$case['name']}: command {$index}");
            }
        }
    }
})->with(SyncCases::FILES);

it('has a schema for exactly the command types there are', function () {
    $schemas = array_map(fn (string $path) => basename($path, '.schema.json'), glob(SyncCases::DIRECTORY.'/commands/*.schema.json'));

    expect($schemas)->toEqualCanonicalizing(CommandTypes::names());
});

it('lists in the README exactly the case files and command types there are', function () {
    $files = array_map(fn (string $path) => basename($path, '.json'), glob(SyncCases::DIRECTORY.'/cases/*.json'));
    $readme = file_get_contents(SyncCases::DIRECTORY.'/README.md');

    expect($files)->toEqualCanonicalizing(SyncCases::FILES);
    foreach ([...array_map(fn (string $file) => "cases/{$file}.json", SyncCases::FILES), ...CommandTypes::names()] as $name) {
        expect($readme)->toContain("`{$name}`");
    }
});

it('gives the tax invoice record exactly the server\'s statuses, and the kinds the feed carries', function () {
    $schema = json_decode(file_get_contents(SyncCases::DIRECTORY.'/tax-invoice.schema.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($schema['properties']['status']['enum'])->toEqualCanonicalizing(InvoiceStatus::values())
        // General-public and consolidated documents are the supplier's books, never on the feed (B14c).
        ->and($schema['properties']['kind']['enum'])->toEqualCanonicalizing([InvoiceKind::Invoice->value, InvoiceKind::RefundNote->value, InvoiceKind::CreditNote->value]);
});
