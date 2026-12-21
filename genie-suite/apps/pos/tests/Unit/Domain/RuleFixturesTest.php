<?php

declare(strict_types=1);

use Tests\Unit\Domain\RuleCases;

/** Every file the README lists: each one has a test that runs all its cases. */
const RULE_FILES = ['rounding', 'modifiers', 'merge', 'bill', 'split', 'transitions', 'permissions', 'pins'];

it('keeps the shared cases well formed: named once, an input, and an expected result or an error', function (string $file) {
    $fixture = RuleCases::read($file);
    $names = array_column($fixture['cases'], 'name');

    expect($fixture['description'])->toBeString()->not->toBeEmpty()
        ->and($names)->toHaveCount(count($fixture['cases']))
        ->and(array_unique($names))->toHaveCount(count($names));

    foreach ($fixture['cases'] as $case) {
        expect($case)->toHaveKey('input')
            ->and(isset($case['expected']) xor isset($case['error']))->toBeTrue("{$case['name']}: one of expected or error");
    }
})->with(RULE_FILES);

it('has no floats in the shared cases: amounts are sen and rates basis points', function (string $file) {
    $floats = [];
    $fixture = RuleCases::read($file);
    array_walk_recursive($fixture, function ($value, $key) use (&$floats) {
        if (is_float($value)) {
            $floats[] = "{$key}: {$value}";
        }
    });

    expect($floats)->toBe([]);
})->with(RULE_FILES);

it('lists in the README exactly the files there are', function () {
    $files = array_map(fn (string $path) => basename($path, '.json'), glob(RuleCases::DIRECTORY.'/*.json'));
    $readme = file_get_contents(RuleCases::DIRECTORY.'/README.md');

    expect($files)->toEqualCanonicalizing(RULE_FILES);
    foreach (RULE_FILES as $file) {
        expect($readme)->toContain("`{$file}.json`");
    }
});
