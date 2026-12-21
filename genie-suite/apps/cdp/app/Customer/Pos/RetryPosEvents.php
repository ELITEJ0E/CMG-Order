<?php

namespace App\Customer\Pos;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queues POS events again: the failed ones after a fix, or with `--stale` the ones still pending long after they
 * were stored, whose job was lost. Processing applies an event only while it is pending, so queueing one twice is
 * harmless.
 */
#[Signature('pos-events:retry
    {--stale : Queue events still pending an hour after they were stored, instead of failed ones}
    {--failure= : Only events that failed with this code, e.g. member_not_found}
    {--tenant= : Only this Tenant\'s events}')]
#[Description('Queue failed POS events again, or with --stale the pending ones whose job was lost')]
final class RetryPosEvents extends Command
{
    /** A pending event is stale once it is older than this: its job has had all its attempts by then. */
    public const STALE_MINUTES = 60;

    public function handle(): int
    {
        $stale = (bool) $this->option('stale');
        $queued = 0;

        PosEvent::query()->withoutGlobalScope('tenant')
            ->when($stale,
                fn (Builder $query) => $query->where('status', PosEventStatus::Pending)->where('received_at', '<', now()->subMinutes(self::STALE_MINUTES)),
                fn (Builder $query) => $query->where('status', PosEventStatus::Failed)
                    ->when($this->option('failure'), fn (Builder $query, string $failure) => $query->where('failure', $failure)),
            )
            ->when($this->option('tenant'), fn (Builder $query, string $tenant) => $query->where('tenant_id', (int) $tenant))
            ->select(['id', 'tenant_id', 'event_id'])
            ->chunkById(500, function ($events) use (&$queued): void {
                foreach ($events as $event) {
                    PosEvent::query()->withoutGlobalScope('tenant')->whereKey($event->id)
                        ->update(['status' => PosEventStatus::Pending, 'failure' => null, 'failure_detail' => null, 'processed_at' => null]);
                    ProcessPosEvent::dispatch($event->tenant_id, $event->event_id);
                    $queued++;
                }
            });

        $this->components->info("Queued {$queued} ".($stale ? 'stale pending' : 'failed').' POS '.str('event')->plural($queued).'.');

        return self::SUCCESS;
    }
}
