<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

// The Dashboard's warehouses, by name (WAREHOUSES=pool_1,silo_mk): where dbt builds each Tenant's marts. Each name is a
// connection, warehouse_<name>, from WAREHOUSE_<NAME>_* (WAREHOUSE_POOL_1_DATABASE); a Tenant's queries go to its
// warehouse's connection, as the Tenant's file names it (App\Services\Warehouse\Warehouses). The names are those the
// data pipeline gives its dlt destinations and dbt targets (data-pipeline/tenants/<slug>.toml). Each warehouse also
// holds the pipeline's run queue, schema `pipeline`, where the Dashboard queues a Tenant's Sync over the same
// connection (App\Services\Sync\TenantSync).
$warehouses = array_values(array_filter(array_map('trim', explode(',', (string) env('WAREHOUSES', '')))));
$warehouseConnections = [];
foreach ($warehouses as $warehouse) {
    if (preg_match('/^[a-z][a-z0-9_]*$/', $warehouse) !== 1) {
        throw new InvalidArgumentException("WAREHOUSES names '{$warehouse}', which is not a warehouse name ([a-z][a-z0-9_]*).");
    }
    $prefix = 'WAREHOUSE_'.strtoupper($warehouse).'_';
    // dbt-owned. core: warehouse dimensions and facts (drill-down); marts: pre-aggregated dashboard marts.
    $warehouseConnections["warehouse_{$warehouse}"] = [
        'driver' => 'pgsql',
        'host' => env($prefix.'HOST', '127.0.0.1'),
        'port' => env($prefix.'PORT', '5432'),
        'database' => env($prefix.'DATABASE'),
        'username' => env($prefix.'USERNAME'),
        'password' => env($prefix.'PASSWORD', ''),
        'charset' => 'utf8',
        'prefix' => '',
        'prefix_indexes' => true,
        'search_path' => 'core,marts',
        'sslmode' => env($prefix.'SSLMODE', 'prefer'),
    ];
}

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                Mysql::ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'genie' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'schema' => env('DB_SCHEMA', 'genie'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'genie',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

        'raw_eios' => [
            'driver' => 'pgsql',
            'host' => env('EIOS_DB_HOST', '127.0.0.1'),
            'port' => env('EIOS_DB_PORT', '5432'),
            'database' => env('EIOS_DB_DATABASE', 'laravel'),
            'username' => env('EIOS_DB_USERNAME', 'raw_user'),
            'password' => env('EIOS_DB_PASSWORD', ''),
            'charset' => env('EIOS_DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => env('EIOS_DB_SCHEMA', 'raw_eios'),
            'schema' => env('EIOS_DB_SCHEMA', 'raw_eios'),
            'sslmode' => env('EIOS_DB_SSLMODE', 'prefer'),
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        'raw_mp' => [
            'driver' => 'pgsql',
            'host' => env('MP_DB_HOST', env('EIOS_DB_HOST', '127.0.0.1')),
            'port' => env('MP_DB_PORT', env('EIOS_DB_PORT', '5432')),
            'database' => env('MP_DB_DATABASE', env('EIOS_DB_DATABASE', 'laravel')),
            'username' => env('MP_DB_USERNAME', env('EIOS_DB_USERNAME', 'raw_user')),
            'password' => env('MP_DB_PASSWORD', env('EIOS_DB_PASSWORD', '')),
            'charset' => env('MP_DB_CHARSET', env('EIOS_DB_CHARSET', 'utf8')),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => env('MP_DB_SCHEMA', 'raw_mp'),
            'schema' => env('MP_DB_SCHEMA', 'raw_mp'),
            'sslmode' => env('MP_DB_SSLMODE', env('EIOS_DB_SSLMODE', 'prefer')),
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        'source_eios' => [
            'driver' => 'sqlsrv',
            'host' => env('SOURCE_EIOS_DB_HOST', '127.0.0.1'),
            'port' => env('SOURCE_EIOS_DB_PORT', '1433'),
            'database' => env('SOURCE_EIOS_DB_DATABASE', 'laravel'),
            'username' => env('SOURCE_EIOS_DB_USERNAME', 'readonly'),
            'password' => env('SOURCE_EIOS_DB_PASSWORD', ''),
            'charset' => env('SOURCE_EIOS_DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'sslmode' => env('SOURCE_EIOS_DB_SSLMODE', 'prefer'),
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

        ...$warehouseConnections,

    ],

    /*
    |--------------------------------------------------------------------------
    | Warehouses
    |--------------------------------------------------------------------------
    |
    | The warehouse names WAREHOUSES lists, each a connection warehouse_<name>
    | above. App\Services\Warehouse\Warehouses routes a Tenant's queries to its own.
    |
    */

    'warehouses' => $warehouses,

    // The Tenants' files, data-pipeline/tenants/<slug>.toml, which name each Tenant's warehouse
    // (App\Services\Warehouse\TenantFilePlacements). The checkout's folder in dev and tests; the image carries its own.
    'tenant_files' => env('TENANT_FILES_PATH', base_path('../../data-pipeline/tenants')),

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
