<?php

use App\Models\Tenant;
use App\Warehouse\WarehouseDatabase;
use App\Warehouse\WarehouseSync;
use Illuminate\Support\Facades\DB;
use Tests\Support\WarehouseMarts;

/*
| Sync Now, from the top bar's data status (CDP prototype v1.1 `wireSync`): the CDP's build queued in its warehouse's
| run queue, or the one queued or running already followed; and when the marts were last built, on every page.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    WarehouseMarts::pipeline();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

function cdpRuns(): array
{
    return DB::connection(WarehouseMarts::FIXTURES)->table('pipeline.runs')->orderBy('id')
        ->get(['product', 'kind', 'tenant_id', 'requested_by', 'requested_by_user', 'status'])
        ->map(fn ($run): array => (array) $run)->all();
}

test('Sync Now queues the CDP\'s build, naming who asked', function () {
    $user = signInToTenant($this->tenant, ['analyst']);

    $response = $this->postJson('/sync')->assertStatus(202);

    expect($response->json('run'))->toMatchArray(['status' => 'queued', 'step' => null])
        ->and(cdpRuns())->toBe([[
            'product' => 'cdp',
            'kind' => 'build',
            'tenant_id' => null,
            'requested_by' => 'cdp',
            'requested_by_user' => (string) $user->id,
            'status' => 'queued',
        ]]);
});

test('a build already queued or running is followed, not queued again, whoever asked for it', function (string $status) {
    $run = WarehouseMarts::run($status, ['step' => $status === 'running' ? 'dbt build' : null]);
    signInToTenant($this->tenant, ['support']);

    $this->postJson('/sync')->assertOk()->assertJson(['run' => ['id' => $run, 'status' => $status]]);

    expect(cdpRuns())->toHaveCount(1);
})->with(['queued', 'running']);

test('a build that has ended is no reason not to queue another', function () {
    WarehouseMarts::run('succeeded');
    WarehouseMarts::run('failed');
    signInToTenant($this->tenant, ['analyst']);

    $this->postJson('/sync')->assertStatus(202);

    expect(collect(cdpRuns())->pluck('status')->all())->toBe(['succeeded', 'failed', 'queued']);
});

test('the pill follows its run until it ends, with when the marts were built', function () {
    WarehouseMarts::refresh('2026-12-06', '2026-12-07 01:30:00+00');
    $run = WarehouseMarts::run('succeeded', ['step' => null]);
    signInToTenant($this->tenant, ['analyst']);

    $this->getJson("/sync/runs/{$run}")->assertOk()->assertExactJson([
        'run' => ['id' => $run, 'status' => 'succeeded', 'step' => null],
        'refreshedAt' => '2026-12-07T01:30:00+00:00',
    ]);
    $this->getJson('/sync/runs/'.($run + 1))->assertNotFound();
});

test('a build that failed only at its Demo data tests built the marts, so the pill reads it as succeeded', function () {
    // The runner's rule (data-pipeline/runner/work.py, BUILT_ITS_DATA): a Demo Tenant's problem is no failed refresh.
    WarehouseMarts::refresh('2026-12-06', '2026-12-07 01:30:00+00');
    $demoData = WarehouseMarts::run('failed', ['step' => WarehouseSync::DEMO_DATA_STEP, 'error' => 'A Demo data test failed']);
    $build = WarehouseMarts::run('failed', ['step' => 'build', 'error' => 'dbt build failed']);
    signInToTenant($this->tenant, ['analyst']);

    $this->getJson("/sync/runs/{$demoData}")->assertOk()->assertExactJson([
        'run' => ['id' => $demoData, 'status' => 'succeeded', 'step' => 'demo data'],
        'refreshedAt' => '2026-12-07T01:30:00+00:00',
    ]);
    $this->getJson("/sync/runs/{$build}")->assertOk()
        ->assertJson(['run' => ['id' => $build, 'status' => 'failed', 'step' => 'build']]);
});

test('a run that is not the CDP\'s build is not its to follow', function () {
    $dashboard = (int) DB::connection(WarehouseMarts::FIXTURES)->table('pipeline.runs')->insertGetId([
        'product' => 'dashboard', 'kind' => 'batch_build', 'requested_by' => 'nightly',
    ]);
    signInToTenant($this->tenant, ['analyst']);

    $this->getJson("/sync/runs/{$dashboard}")->assertNotFound();
});

test('every page says when the marts were built, the day they are as of, and the build in progress', function () {
    WarehouseMarts::refresh('2026-12-06', '2026-12-07 01:30:00+00');
    $run = WarehouseMarts::run('running', ['step' => 'dbt build']);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/settings/products')->assertInertia(fn ($page) => $page->where('sync', [
        'refreshedAt' => '2026-12-07T01:30:00+00:00',
        'asOf' => '2026-12-06',
        'run' => ['id' => $run, 'status' => 'running', 'step' => 'dbt build'],
    ]));
});

test('a warehouse that cannot be read leaves the pill empty rather than failing the page', function () {
    config(['database.connections.'.WarehouseDatabase::CONNECTION.'.database' => 'genie_cdp_warehouse_missing']);
    DB::purge(WarehouseDatabase::CONNECTION);
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/settings/products')->assertOk()
        ->assertInertia(fn ($page) => $page->where('sync', ['refreshedAt' => null, 'asOf' => null, 'run' => null]));
});

test('Sync Now is for staff signed in to the CDP', function () {
    $this->postJson('/sync')->assertUnauthorized();

    expect(cdpRuns())->toBe([]);
});
