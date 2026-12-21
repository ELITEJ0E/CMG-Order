<?php

namespace App\Services\Sync;

use App\Models\PipelineRun;
use App\Services\Warehouse\Warehouses;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;

/**
 * Starts a Tenant's Sync and reports its state, through the data pipeline's run queue in the Tenant's warehouse
 * (schema `pipeline`): a Sync is a run request there, which the pipeline's runner claims, runs and records
 * (data-pipeline/runner/, PipelineRun). The Dashboard queues it over its warehouse connection, as dashboard_reader,
 * which may insert a request and read runs there and nothing else.
 *
 * A Tenant has at most one Sync queued or running: starting another follows that one, whether the Sync button or the
 * nightly queued it. The runner runs a warehouse's runs one at a time, oldest first; it fails a run that waited too
 * long, outlived its timeout or lost its runner, so a run here always ends.
 */
class TenantSync
{
    public function __construct(private readonly Warehouses $warehouses) {}

    public function start(int $tenantId, ?int $requestedBy = null): SyncStart
    {
        $connection = DB::connection($this->warehouses->connectionFor($tenantId));

        // A request that loses a race with the same Sync (another user's click) finds it on the next turn.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $active = $this->activeRun($tenantId);
            if ($active !== null) {
                return new SyncStart($active, started: false);
            }

            $inserted = $this->insertRequest($connection, $tenantId, $requestedBy);
            if ($inserted !== null) {
                return new SyncStart(PipelineRun::syncsOf($tenantId)->findOrFail($inserted), started: true);
            }
        }

        throw new RuntimeException("Could not queue Tenant {$tenantId}'s Sync: the same Sync kept finishing and starting.");
    }

    /**
     * What the Sync button needs: when the Tenant's figures were last refreshed, and the Sync in progress. Every page
     * shares it, so a queue that can't be read leaves it empty (and reported) rather than failing the page; the Sync
     * button itself still fails loudly.
     *
     * @return array{refreshedAt: ?string, run: array{id: int, status: string, step: string|null}|null}
     */
    public function state(int $tenantId): array
    {
        try {
            return [
                'refreshedAt' => $this->refreshedAt($tenantId),
                'run' => $this->activeRun($tenantId)?->toClient(),
            ];
        } catch (PDOException $exception) {
            report($exception);

            return ['refreshedAt' => null, 'run' => null];
        }
    }

    /** When the Tenant's last Sync finished: today's figures are as of then. */
    public function refreshedAt(int $tenantId): ?string
    {
        $finishedAt = PipelineRun::syncsOf($tenantId)
            ->where('status', 'succeeded')
            ->max('finished_at');

        return $finishedAt === null ? null : Carbon::parse($finishedAt)->tz(config('app.timezone'))->toIso8601String();
    }

    public function activeRun(int $tenantId): ?PipelineRun
    {
        return PipelineRun::syncsOf($tenantId)->active()->orderBy('id')->first();
    }

    /** One of the Tenant's Syncs, or null when it is not one (another Tenant's, or another kind of run). */
    public function find(int $tenantId, int $runId): ?PipelineRun
    {
        return PipelineRun::syncsOf($tenantId)->find($runId);
    }

    /**
     * Only what to run and who asked: the runner sets everything else. A request for the same Sync already queued or
     * running hits runs_one_active_request and inserts nothing (null). Read-write, though the warehouse login's
     * transactions are read-only by default: this insert is the one write it may make. A stuck warehouse fails the
     * Sync button after 5 seconds rather than hanging the request.
     */
    private function insertRequest(ConnectionInterface $connection, int $tenantId, ?int $requestedBy): ?int
    {
        return $connection->transaction(function () use ($connection, $tenantId, $requestedBy): ?int {
            $connection->statement('set transaction read write');
            $connection->statement("set local statement_timeout = '5s'");
            $inserted = $connection->selectOne(
                'insert into pipeline.runs (product, kind, tenant_id, requested_by, requested_by_user)
                 values (?, ?, ?, ?, ?)
                 on conflict do nothing
                 returning id',
                [PipelineRun::PRODUCT, PipelineRun::KIND_SYNC, $tenantId, 'dashboard', $requestedBy === null ? null : (string) $requestedBy],
            );

            return $inserted === null ? null : (int) $inserted->id;
        });
    }
}
