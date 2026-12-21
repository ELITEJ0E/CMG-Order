<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * A run of the data pipeline: a load or a build, in the queue of the warehouse it works in (table `pipeline.runs`,
 * data-pipeline/runner/). Whoever wants one queues it; the pipeline's runner claims it, runs it and records its steps
 * and outcome. A Tenant's runs are in its own warehouse, so a query names the Tenant (`forTenant`), as the marts' do.
 * The Dashboard queues a Tenant's Sync and reads runs, nothing else: its warehouse login, dashboard_reader, can't
 * change a run (App\Services\Sync\TenantSync queues them).
 *
 * It reads its Tenants' Syncs only, never a warehouse's batch build, so a batch build that failed at its last step,
 * the Demo data tests (`demo data`), never reaches its users. That run built its data, the runner's rule
 * (data-pipeline/runner/work.py, BUILT_ITS_DATA): a reader of batch builds here would follow it, as the CDP's
 * App\Warehouse\WarehouseSync does.
 *
 * @property int $id
 * @property string $product
 * @property string $kind
 * @property int|null $tenant_id
 * @property string $status queued, running, succeeded or failed
 * @property list<array{step: string, status: string, started_at?: string, finished_at?: string, error?: string}> $steps
 * @property string|null $step the step running, or the one the run failed at
 * @property string|null $error
 */
class PipelineRun extends WarehouseModel
{
    public const PRODUCT = 'dashboard';

    /** A Tenant's Sync: today's tables, from the Sync button. */
    public const KIND_SYNC = 'sync';

    /** A Tenant's nightly load: every table. The runner queues it. */
    public const KIND_FULL_SYNC = 'full_sync';

    /** The kinds that load one Tenant's sources: what "the Tenant's Sync" means here. */
    public const TENANT_KINDS = [self::KIND_SYNC, self::KIND_FULL_SYNC];

    public const ACTIVE = ['queued', 'running'];

    protected $table = 'pipeline.runs';

    /** The Dashboard never writes a run through the model: TenantSync inserts the request itself. */
    protected $guarded = ['*'];

    protected $casts = [
        'id' => 'integer',
        'tenant_id' => 'integer',
        'steps' => 'array',
        'requested_at' => 'datetime',
        'started_at' => 'datetime',
        'heartbeat_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * A Tenant's Syncs, in its warehouse: the Dashboard's loads of that Tenant, from the Sync button or the nightly.
     *
     * @return Builder<self>
     */
    public static function syncsOf(int $tenantId): Builder
    {
        return self::forTenant($tenantId)
            ->where('product', self::PRODUCT)
            ->whereIn('kind', self::TENANT_KINDS);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', self::ACTIVE);
    }

    /**
     * What the Sync button follows: the run, its status, and the step it is at.
     *
     * @return array{id: int, status: string, step: string|null}
     */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'step' => $this->step,
        ];
    }
}
