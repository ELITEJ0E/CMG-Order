<?php

use App\Models\PipelineRun;
use App\Services\Warehouse\Placements;
use App\Services\Warehouse\Warehouses;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestPlacements;

/** The one warehouse the tests have (phpunit.xml): the marts' tables, and the pipeline's run queue, in the test database. */
const TEST_WAREHOUSE = 'pool_1';

/** The test warehouse's connection, where its run queue is. */
function pipelineConnection(): Connection
{
    return DB::connection(Warehouses::connectionName(TEST_WAREHOUSE));
}

/**
 * The test warehouse's run queue, schema `pipeline`, made by the runner's own migrations (data-pipeline/runner/
 * migrations/), so the Dashboard is tested against the table the runner keeps. TestCase migrates it once per process
 * and empties it before each test.
 */
function migratePipelineSchema(): void
{
    $connection = pipelineConnection();
    $connection->transaction(function () use ($connection) {
        // As the runner migrates (runner/db.py): under its lock, each file once, so two test processes on one
        // database migrate once.
        $connection->select("select pg_advisory_xact_lock(hashtext('pipeline.migrate'))");
        $connection->statement('create schema if not exists pipeline');
        $connection->statement(
            'create table if not exists pipeline.schema_migrations (version text primary key, applied_at timestamptz not null default now())'
        );
        $applied = $connection->table('pipeline.schema_migrations')->pluck('version')->all();
        $files = glob(base_path('../../data-pipeline/runner/migrations/*.sql')) ?: [];
        sort($files);
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (! in_array($version, $applied, true)) {
                $connection->unprepared((string) file_get_contents($file));
                $connection->table('pipeline.schema_migrations')->insert(['version' => $version]);
            }
        }
    });
}

/**
 * Places a Tenant in a warehouse, as its file in data-pipeline/tenants/ would: the Dashboard reads a Tenant's marts
 * and Syncs from that warehouse only. Every Tenant a test creates is placed in the test warehouse (tests/TestCase.php);
 * `replace: false` leaves a Tenant placed already where it is, and a null warehouse takes its placement away.
 */
function placeTenant(int $tenantId, ?string $warehouse = TEST_WAREHOUSE, bool $replace = true): void
{
    $placements = app(Placements::class);
    assert($placements instanceof TestPlacements);
    $placements->place($tenantId, $warehouse, $replace);
}

/**
 * A run of the Dashboard's in the test warehouse's queue, as the runner would have left it: claimed by a runner once it
 * ran, settled with its finish time. Written as the test database's superuser, which, unlike the Dashboard's login, may
 * set every column.
 *
 * @param  array<string, mixed>  $attributes
 */
function pipelineRun(int $tenantId, string $status, array $attributes = []): PipelineRun
{
    $settled = in_array($status, ['succeeded', 'failed'], true);
    $values = [
        'product' => PipelineRun::PRODUCT,
        'kind' => PipelineRun::KIND_SYNC,
        'tenant_id' => $tenantId,
        'requested_by' => 'dashboard',
        'status' => $status,
        'runner' => $status === 'queued' ? null : 'test-runner',
        'started_at' => $status === 'queued' ? null : now(),
        'heartbeat_at' => $status === 'queued' ? null : now(),
        'finished_at' => $settled ? now() : null,
        ...$attributes,
    ];
    if (isset($values['steps']) && is_array($values['steps'])) {
        $values['steps'] = json_encode($values['steps']);
    }

    return PipelineRun::inWarehouse(TEST_WAREHOUSE)->findOrFail(pipelineConnection()->table('pipeline.runs')->insertGetId($values));
}

/**
 * Runs the callback while the test warehouse can't be reached (its connection names a database that does not exist),
 * then reconnects.
 */
function whileWarehouseIsDown(Closure $callback): mixed
{
    $connection = Warehouses::connectionName(TEST_WAREHOUSE);
    $database = config("database.connections.{$connection}.database");
    config(["database.connections.{$connection}.database" => "{$database}_missing"]);
    DB::purge($connection);

    try {
        return $callback();
    } finally {
        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);
    }
}
