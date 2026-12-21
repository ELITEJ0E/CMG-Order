<?php

use App\Services\Warehouse\Warehouses;
use Illuminate\Support\Facades\ParallelTesting;

// Genie\Testing\ParallelDatabases: the test warehouse is the test database itself, so under --parallel both move to
// the worker's copy, whether a test uses a database trait or not (this one does not).
test('each parallel worker has its test database and test warehouse on its own copy', function () {
    $token = ParallelTesting::token();
    $default = config('database.connections.'.config('database.default').'.database');

    expect($default)->toEndWith("_test_{$token}")
        ->and(config('database.connections.'.Warehouses::connectionName(TEST_WAREHOUSE).'.database'))->toBe($default);
})->skip(fn (): bool => ! ParallelTesting::token(), 'runs under --parallel only');
