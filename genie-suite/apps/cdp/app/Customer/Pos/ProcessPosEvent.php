<?php

namespace App\Customer\Pos;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Processes one stored POS event, as its Tenant. The event row is locked while it is applied, and only a pending
 * event is applied, so a job queued twice (a retry, the stale sweep) does the work once. One its order had already
 * reached the version of is marked superseded, with that version.
 */
final class ProcessPosEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** It runs on the Customer API's own queue, whose jobs live in its database (ADR-025). */
    public function __construct(public readonly int $tenantId, public readonly string $eventId)
    {
        $this->onConnection(CustomerDatabase::CONNECTION);
    }

    /**
     * Seconds between attempts: about 20 minutes in all, for a void that arrives before its order.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(ApplyPosEvent $apply): void
    {
        CurrentTenant::run($this->tenantId, function () use ($apply): void {
            try {
                CustomerDatabase::transaction(function () use ($apply): void {
                    $event = PosEvent::query()->where('event_id', $this->eventId)->lockForUpdate()->first();

                    if ($event?->status !== PosEventStatus::Pending) {
                        return;
                    }

                    $supersededBy = $apply->handle($event);
                    $event->forceFill([
                        'status' => $supersededBy === null ? PosEventStatus::Processed : PosEventStatus::Superseded,
                        'superseded_by_version' => $supersededBy,
                        'processed_at' => now(),
                    ])->save();
                });
            } catch (PosEventFailed $failure) {
                if ($failure->retryable && $this->attempts() < $this->tries) {
                    $this->release($this->backoff()[$this->attempts() - 1] ?? 900);

                    return;
                }

                $this->markFailed($failure->failure, $failure->getMessage());
            }
        });
    }

    /**
     * Out of attempts on an unexpected error: the event stays in the inbox, failed, for `pos-events:retry`.
     */
    public function failed(Throwable $exception): void
    {
        CurrentTenant::run($this->tenantId, fn () => $this->markFailed('processing_error', $exception->getMessage()));
    }

    private function markFailed(string $failure, string $detail): void
    {
        $marked = PosEvent::query()
            ->where('event_id', $this->eventId)
            ->where('status', PosEventStatus::Pending)
            ->update([
                'status' => PosEventStatus::Failed,
                'failure' => $failure,
                'failure_detail' => $detail,
                'processed_at' => now(),
            ]);

        if ($marked > 0) {
            Log::warning('A POS event failed.', [
                'tenant_id' => $this->tenantId,
                'event_id' => $this->eventId,
                'failure' => $failure,
                'detail' => $detail,
            ]);
        }
    }
}
