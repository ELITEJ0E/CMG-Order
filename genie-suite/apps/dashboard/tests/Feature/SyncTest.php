<?php

use App\Models\PipelineRun;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sync\TenantSync;
use App\Services\Warehouse\TenantNotPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user = User::factory()->create(['tenant_id' => $this->tenant->id]);
});

describe('starting a Sync', function () {
    it('queues a Sync of the signed-in Tenant for the pipeline\'s runner', function () {
        $response = $this->actingAs($this->user)->postJson('/sync');

        $run = PipelineRun::inWarehouse(TEST_WAREHOUSE)->sole();
        $response->assertStatus(202)->assertExactJson(['run' => ['id' => $run->id, 'status' => 'queued', 'step' => null]]);
        expect($run->product)->toBe('dashboard')
            ->and($run->kind)->toBe('sync')
            ->and($run->tenant_id)->toBe($this->tenant->id)
            ->and($run->requested_by)->toBe('dashboard')
            ->and($run->requested_by_user)->toBe((string) $this->user->id)
            ->and($run->steps)->toBe([]);
    });

    it('follows the Sync already running instead of queuing a second one', function () {
        $running = pipelineRun($this->tenant->id, 'running', ['step' => 'transform']);

        $this->actingAs($this->user)->postJson('/sync')
            ->assertOk()
            ->assertExactJson(['run' => ['id' => $running->id, 'status' => 'running', 'step' => 'transform']]);

        expect(PipelineRun::inWarehouse(TEST_WAREHOUSE)->count())->toBe(1);
    });

    it('follows the nightly\'s load of the Tenant', function () {
        $nightly = pipelineRun($this->tenant->id, 'queued', ['kind' => 'full_sync', 'requested_by' => 'nightly']);

        $this->actingAs($this->user)->postJson('/sync')->assertOk()->assertJsonPath('run.id', $nightly->id);

        expect(PipelineRun::inWarehouse(TEST_WAREHOUSE)->count())->toBe(1);
    });

    it('lets another Tenant queue while one Tenant syncs', function () {
        pipelineRun(Tenant::factory()->create()->id, 'running');

        $this->actingAs($this->user)->postJson('/sync')->assertStatus(202);

        expect(PipelineRun::inWarehouse(TEST_WAREHOUSE)->where('tenant_id', $this->tenant->id)->count())->toBe(1);
    });

    it('queues a new Sync once the last one finished', function () {
        $done = pipelineRun($this->tenant->id, 'failed', ['error' => 'Timed out after 1800 seconds.']);

        $this->actingAs($this->user)->postJson('/sync')->assertStatus(202);

        expect(PipelineRun::inWarehouse(TEST_WAREHOUSE)->where('id', '!=', $done->id)->sole()->status)->toBe('queued');
    });

    it('merges a request that races another for the same Sync', function () {
        // The other request's run is queued in between this one's look and its insert: the insert hits
        // runs_one_active_request, and this request follows the other's run.
        $other = null;
        $raced = false;
        pipelineConnection()->listen(function ($query) use (&$other, &$raced) {
            if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"runs"')) {
                $raced = true;
                $other = pipelineRun($this->tenant->id, 'queued');
            }
        });

        $this->actingAs($this->user)->postJson('/sync')->assertOk()->assertJsonPath('run.id', $other->id);

        expect(PipelineRun::inWarehouse(TEST_WAREHOUSE)->count())->toBe(1);
    });

    it('requires sign-in', function () {
        $this->postJson('/sync')->assertUnauthorized();

        expect(PipelineRun::inWarehouse(TEST_WAREHOUSE)->exists())->toBeFalse();
    });
});

describe('polling a Sync', function () {
    it('reports the run, its step, and when the marts were last rebuilt', function () {
        pipelineRun($this->tenant->id, 'succeeded', ['finished_at' => '2026-10-21 19:05:00+00']);
        pipelineRun($this->tenant->id, 'succeeded', ['kind' => 'full_sync', 'finished_at' => '2026-10-20 19:05:00+00']);
        pipelineRun($this->tenant->id, 'failed', ['finished_at' => '2026-10-22 01:00:00+00']);
        $run = pipelineRun($this->tenant->id, 'running', ['step' => 'ingest:eios_hh']);

        $this->actingAs($this->user)->getJson("/sync/runs/{$run->id}")
            ->assertOk()
            ->assertExactJson([
                'run' => ['id' => $run->id, 'status' => 'running', 'step' => 'ingest:eios_hh'],
                'refreshedAt' => '2026-10-21T19:05:00+00:00',
            ]);
    });

    it('counts the nightly\'s load as a refresh, and never the CDP\'s runs or the batch build', function () {
        pipelineRun($this->tenant->id, 'succeeded', ['kind' => 'full_sync', 'finished_at' => '2026-10-21 19:05:00+00']);
        pipelineRun($this->tenant->id, 'succeeded', ['kind' => 'batch_build', 'tenant_id' => null, 'finished_at' => '2026-10-22 19:05:00+00']);
        pipelineRun($this->tenant->id, 'succeeded', ['product' => 'cdp', 'kind' => 'build', 'tenant_id' => null, 'finished_at' => '2026-10-22 19:05:00+00']);
        $run = pipelineRun($this->tenant->id, 'queued');

        $this->actingAs($this->user)->getJson("/sync/runs/{$run->id}")
            ->assertOk()
            ->assertJsonPath('refreshedAt', '2026-10-21T19:05:00+00:00');
    });

    it('hides another Tenant\'s run, and runs that are not a Sync', function () {
        $others = pipelineRun(Tenant::factory()->create()->id, 'queued');
        $build = pipelineRun($this->tenant->id, 'queued', ['product' => 'cdp', 'kind' => 'build', 'tenant_id' => null]);

        $this->actingAs($this->user)->getJson("/sync/runs/{$others->id}")->assertNotFound();
        $this->actingAs($this->user)->getJson("/sync/runs/{$build->id}")->assertNotFound();
        $this->actingAs($this->user)->getJson('/sync/runs/999999')->assertNotFound();
    });

    it('shares the Sync state with every page', function () {
        pipelineRun($this->tenant->id, 'succeeded', ['finished_at' => '2026-10-21 19:05:00+00']);
        $run = pipelineRun($this->tenant->id, 'running', ['step' => 'transform']);

        $this->actingAs($this->user)->get(sharedPropsPage())
            ->assertInertia(fn ($page) => $page
                ->where('sync.refreshedAt', '2026-10-21T19:05:00+00:00')
                ->where('sync.run', ['id' => $run->id, 'status' => 'running', 'step' => 'transform']));
    });

    it('leaves the shared Sync state empty, and reported, while the Tenant\'s queue can\'t be read', function () {
        pipelineRun($this->tenant->id, 'succeeded');

        $state = whileWarehouseIsDown(fn () => app(TenantSync::class)->state($this->tenant->id));

        expect($state)->toBe(['refreshedAt' => null, 'run' => null]);
    });

    it('queues a Sync only for a Tenant whose file names its warehouse', function () {
        placeTenant($this->tenant->id, null);

        $this->withoutExceptionHandling();
        expect(fn () => $this->actingAs($this->user)->postJson('/sync'))->toThrow(TenantNotPlaced::class);
    });
});
