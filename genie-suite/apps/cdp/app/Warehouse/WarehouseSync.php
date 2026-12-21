<?php

namespace App\Warehouse;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Sync Now (the top bar's data status, CDP prototype v1.1 `wireSync`): queues the CDP's build in its warehouse's run
 * queue, `pipeline.runs` (data-pipeline/runner/), which the pipeline's runner claims, runs and settles; and says when
 * the marts were last built. The PHP twin of the runner's `request_run` (runs.py) and of the Dashboard's TenantSync.
 *
 * The CDP's build covers every Tenant at once, so a build already queued or running, whoever asked for it (staff of
 * another Tenant, the nightly, a deploy), is followed rather than queued again. Anyone signed in to the CDP may ask for
 * it. The CDP queues it over its warehouse connection as cdp_reader, which may read the runs and insert a request naming
 * only what to run and who asked, its one write there (infra/postgres/grants/warehouse.sql).
 *
 * A build that failed at its last step, the Demo data tests (DEMO_DATA_STEP), built the marts: it reads as succeeded
 * here, so a Demo Tenant's problem never tells another Tenant's staff their refresh failed. The rule is the runner's
 * (data-pipeline/runner/work.py, BUILT_ITS_DATA); the run stays failed in the queue, for its operators.
 */
final class WarehouseSync
{
    public const PRODUCT = 'cdp';

    public const KIND = 'build';

    /** Who asked, as the runner records it (`requested_by`). */
    public const REQUESTED_BY = 'cdp';

    /** A build's last step, the Demo data tests: the runner's DEMO_DATA_STEP (data-pipeline/runner/work.py). */
    public const DEMO_DATA_STEP = 'demo data';

    private const RUNS = 'pipeline.runs';

    private const ACTIVE = ['queued', 'running'];

    /**
     * Queues a build, or finds the one queued or running already. `started` is whether this request queued it.
     *
     * @return array{run: array{id: int, status: string, step: string|null}, started: bool}
     */
    public function start(?int $userId): array
    {
        // A request that loses a race with the same build (another person's click) finds it on the next turn.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $active = $this->activeRun();

            if ($active !== null) {
                return ['run' => $active, 'started' => false];
            }

            $inserted = $this->insertRequest($userId);

            if ($inserted !== null) {
                return ['run' => $this->find($inserted) ?? throw new RuntimeException("The CDP build {$inserted} just queued is gone."), 'started' => true];
            }
        }

        throw new RuntimeException('Could not queue the CDP build: the same build kept finishing and starting.');
    }

    /**
     * What the data status pill needs on every page: when the marts were last built, the day their figures are as of
     * (the last Closed Day), and the build in progress. A warehouse that can't be read leaves them empty (and reported)
     * rather than failing the page; Sync Now itself still fails loudly.
     *
     * @return array{refreshedAt: string|null, asOf: string|null, run: array{id: int, status: string, step: string|null}|null}
     */
    public function state(): array
    {
        try {
            $facts = FactsAsOf::latest();
        } catch (Throwable $exception) {
            report($exception);
            $facts = null;
        }

        try {
            $run = $this->activeRun();
        } catch (Throwable $exception) {
            report($exception);
            $run = null;
        }

        return [
            'refreshedAt' => self::moment($facts),
            'asOf' => $facts?->date->toDateString(),
            'run' => $run,
        ];
    }

    /** When the marts were last built, or null before their first build. */
    public function refreshedAt(): ?string
    {
        return self::moment(FactsAsOf::latest());
    }

    /**
     * One of the CDP's builds, or null when the run is not one (the Dashboard never queues here, but a run's ID is
     * no proof of its kind).
     *
     * @return array{id: int, status: string, step: string|null}|null
     */
    public function find(int $runId): ?array
    {
        return self::toClient($this->builds()->where('id', $runId)->first(['id', 'status', 'step']));
    }

    /**
     * @return array{id: int, status: string, step: string|null}|null
     */
    private function activeRun(): ?array
    {
        return self::toClient($this->builds()->whereIn('status', self::ACTIVE)->orderBy('id')->first(['id', 'status', 'step']));
    }

    private function builds(): Builder
    {
        return WarehouseDatabase::connection()->table(self::RUNS)->where('product', self::PRODUCT)->where('kind', self::KIND);
    }

    /**
     * Only what to run and who asked: the runner sets everything else. A request for the build already queued or
     * running hits runs_one_active_request and inserts nothing (null). Read-write, though the connection's
     * transactions are read-only by default (WarehouseDatabase): this insert is the one write it may make. The
     * connection's 5-second statement timeout fails Sync Now rather than hanging it on a stuck warehouse.
     */
    private function insertRequest(?int $userId): ?int
    {
        $connection = WarehouseDatabase::connection();

        return $connection->transaction(function () use ($connection, $userId): ?int {
            $connection->statement('set transaction read write');
            $inserted = $connection->selectOne(
                'insert into '.self::RUNS.' (product, kind, tenant_id, requested_by, requested_by_user)
                 values (?, ?, null, ?, ?)
                 on conflict do nothing
                 returning id',
                [self::PRODUCT, self::KIND, self::REQUESTED_BY, $userId === null ? null : (string) $userId],
            );

            return $inserted === null ? null : (int) $inserted->id;
        });
    }

    private static function moment(?FactsAsOf $facts): ?string
    {
        return $facts === null ? null : Carbon::instance($facts->builtAt)->tz(config('app.timezone'))->toIso8601String();
    }

    /**
     * What the pill follows: the run, its status, and the step it is at. A run that failed at DEMO_DATA_STEP built the
     * marts, so it is succeeded here (the runner's rule, above).
     *
     * @return array{id: int, status: string, step: string|null}|null
     */
    private static function toClient(?object $run): ?array
    {
        if ($run === null) {
            return null;
        }

        $builtTheMarts = $run->status === 'failed' && $run->step === self::DEMO_DATA_STEP;
        $status = $builtTheMarts ? 'succeeded' : (string) $run->status;

        return ['id' => (int) $run->id, 'status' => $status, 'step' => $run->step];
    }
}
