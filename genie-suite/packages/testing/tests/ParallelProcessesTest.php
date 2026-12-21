<?php

use Genie\Testing\ParallelProcesses;
use Pest\Plugins\Parallel;

/*
 * packages/testing/ParallelProcesses.php, the Pest plugin every app lists in its composer.json. Run by the CDP's Unit
 * suite, like WorktreeDatabasesTest.
 */

function parallelArguments(string ...$arguments): array
{
    return (new ParallelProcesses)->handleArguments(['vendor/bin/pest', ...$arguments]);
}

test('a parallel run gets 4 workers', function (string $flag) {
    expect(parallelArguments($flag))->toBe(['vendor/bin/pest', $flag, '--processes=4']);
})->with(['--parallel', '-p']);

test('a parallel run keeps its other arguments', function () {
    expect(parallelArguments('--parallel', 'tests/Feature/Segments', '--filter=trend'))
        ->toBe(['vendor/bin/pest', '--parallel', 'tests/Feature/Segments', '--filter=trend', '--processes=4']);
});

test('a run that names its own worker count keeps it', function (array $arguments) {
    expect(parallelArguments(...$arguments))->toBe(['vendor/bin/pest', ...$arguments]);
})->with([
    'processes=' => [['--parallel', '--processes=8']],
    'processes, then the count' => [['--parallel', '--processes', '8']],
    'max-processes' => [['--parallel', '--max-processes=2']],
]);

test('a serial run is left alone', function () {
    expect(parallelArguments('tests/Feature', '--filter=processes'))->toBe(['vendor/bin/pest', 'tests/Feature', '--filter=processes']);
});

test('a run Pest makes serial gets no worker count, which PHPUnit would refuse', function (array $arguments) {
    expect(parallelArguments(...$arguments))->toBe(['vendor/bin/pest', ...$arguments]);
})->with([
    'flaky' => [['--parallel', '--flaky']],
    'todos' => [['-p', '--todos']],
    'issue=' => [['--parallel', '--issue=12']],
    'issue, then the number' => [['--parallel', '--issue', '12']],
]);

test('an argument bin/pest has already taken out still makes the run serial', function () {
    $argv = $_SERVER['argv'];
    $_SERVER['argv'] = ['vendor/bin/pest', '--parallel', '--todos'];

    try {
        expect(parallelArguments('--parallel'))->toBe(['vendor/bin/pest', '--parallel']);
    } finally {
        $_SERVER['argv'] = $argv;
    }
});

test('the serial arguments are the ones Pest makes serial', function () {
    $pests = (new ReflectionClassConstant(Parallel::class, 'UNSUPPORTED_ARGUMENTS'))->getValue();

    expect(ParallelProcesses::SERIAL_UNDER_PEST)->toEqualCanonicalizing($pests);
});
