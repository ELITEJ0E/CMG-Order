<?php

use App\Customer\CustomerDatabase;
use App\Warehouse\WarehouseDatabase;
use Illuminate\Support\Facades\ParallelTesting;

test('each parallel worker has its own copy of all three databases', function () {
    $token = ParallelTesting::token();

    foreach ([config('database.default'), CustomerDatabase::CONNECTION, WarehouseDatabase::CONNECTION] as $connection) {
        expect(config("database.connections.{$connection}.database"))->toEndWith("_test_{$token}");
    }
})->skip(fn (): bool => ! ParallelTesting::token(), 'runs under --parallel only');
