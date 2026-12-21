<?php

use Genie\Testing\ParallelDatabases;

/*
 * packages/testing/ParallelDatabases.php: which connections a parallel worker moves to which copy. Run by the CDP's
 * Unit suite, like WorktreeDatabasesTest. Making and dropping the copies is checked by each app's parallel run
 * (apps/cdp/tests/Feature/ParallelDatabasesTest.php).
 */

function pgsqlTestConnection(string $database): array
{
    return ['driver' => 'pgsql', 'database' => $database];
}

test('every connection naming a test database moves to its own copy', function () {
    $plan = ParallelDatabases::plan([
        'pgsql' => pgsqlTestConnection('genie_cdp_testing'),
        'customer' => pgsqlTestConnection('genie_cdp_customer_testing'),
        'warehouse' => pgsqlTestConnection('genie_cdp_warehouse_testing'),
    ], 'pgsql', '3');

    expect($plan)->toBe([
        'copies' => [
            'genie_cdp_testing' => 'genie_cdp_testing_test_3',
            'genie_cdp_customer_testing' => 'genie_cdp_customer_testing_test_3',
            'genie_cdp_warehouse_testing' => 'genie_cdp_warehouse_testing_test_3',
        ],
        'connections' => [
            'pgsql' => 'genie_cdp_testing_test_3',
            'customer' => 'genie_cdp_customer_testing_test_3',
            'warehouse' => 'genie_cdp_warehouse_testing_test_3',
        ],
        'default' => 'genie_cdp_testing',
    ]);
});

test('a connection naming the default database follows the default copy', function () {
    $plan = ParallelDatabases::plan([
        'pgsql' => pgsqlTestConnection('genie_testing_tenant_sim'),
        'warehouse_pool_1' => pgsqlTestConnection('genie_testing_tenant_sim'),
    ], 'pgsql', '1');

    expect($plan['copies'])->toBe(['genie_testing_tenant_sim' => 'genie_testing_tenant_sim_test_1'])
        ->and($plan['connections'])->toBe([
            'pgsql' => 'genie_testing_tenant_sim_test_1',
            'warehouse_pool_1' => 'genie_testing_tenant_sim_test_1',
        ]);
});

test('a connection Laravel has switched already keeps its copy', function () {
    $plan = ParallelDatabases::plan([
        'pgsql' => pgsqlTestConnection('genie_testing_test_2'),
        'warehouse_pool_1' => pgsqlTestConnection('genie_testing'),
    ], 'pgsql', '2');

    expect($plan['default'])->toBe('genie_testing')
        ->and($plan['copies'])->toBe(['genie_testing' => 'genie_testing_test_2'])
        ->and($plan['connections'])->toBe(['pgsql' => 'genie_testing_test_2', 'warehouse_pool_1' => 'genie_testing_test_2']);
});

test('only the default connection is read back: another whose name ends in the worker suffix keeps it', function () {
    $plan = ParallelDatabases::plan([
        'pgsql' => pgsqlTestConnection('genie_cdp_testing_test_2'),
        'customer' => pgsqlTestConnection('genie_cdp_customer_testing_test_2'),
    ], 'pgsql', '2');

    expect($plan['copies'])->toBe([
        'genie_cdp_testing' => 'genie_cdp_testing_test_2',
        'genie_cdp_customer_testing_test_2' => 'genie_cdp_customer_testing_test_2_test_2',
    ]);
});

test('connections that name no test database, or are not PostgreSQL, stay as they are', function () {
    $plan = ParallelDatabases::plan([
        'pgsql' => pgsqlTestConnection('genie_testing'),
        'raw_eios' => pgsqlTestConnection('postgres'),
        'sqlite' => ['driver' => 'sqlite', 'database' => 'genie_testing'],
        'unset' => ['driver' => 'pgsql', 'database' => null],
    ], 'pgsql', '1');

    expect($plan['connections'])->toBe(['pgsql' => 'genie_testing_test_1']);
});

test('a database name outside a-z, 0-9 and _ is refused', function () {
    ParallelDatabases::plan(['pgsql' => pgsqlTestConnection('genie_testing"; drop database x; --')], 'pgsql', '1');
})->throws(RuntimeException::class, 'only a-z, 0-9 and _');
