<?php

namespace App\Cdp;

use App\Domain\Sync\Time;
use App\Models\CdpOutboxRow;
use App\Models\MemberCapture;
use App\Outbox\Backoff;
use App\Outbox\OutboxStatus;
use App\Tenancy\PosTenants;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends a Tenant's due events to the CDP (B11; the CDP's contract §4.1), oldest first, in batches of up to 100, until
 * none is due. One at a time per Tenant. It retries by rows, not by job:
 *
 * - An order's events go in order: one waits while an earlier one of its order is in backoff, parked or failed (an
 *   earlier one the CDP rejected does not hold it).
 * - `accepted` and `duplicate` are delivered; `rejected` is a POS bug, logged and never sent again.
 * - Unreachable, a timeout, a 5xx, a 429, a 401 after a fresh token: the batch backs off (1, 2, 4 minutes... at most
 *   an hour; a 429's `Retry-After` if longer), and a row 7 days old is given up (`failed`, a critical log).
 * - A 403 (the Tenant lost the CDP) parks the batch, as does a Tenant the directory says has no CDP: `pos:cdp-outbox`
 *   tries parked rows again hourly while they last. A 400 or 409 fails the batch at once, logged.
 *
 * A capture's phone and consent are merged into its `OrderCompleted` only here, and forgotten once the CDP has it.
 */
final class DeliverCdpEvents implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const BATCH = 100;

    /** Batches one run sends at most; the sweep dispatches it again for the rest. */
    private const MAX_BATCHES = 20;

    public int $tries = 1;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $tenantId) {}

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(CdpClient $cdp, PosTenants $tenants, MemberCaptures $captures): void
    {
        try {
            $offered = $tenants->hasCdp($this->tenantId);
        } catch (TenantDirectoryUnavailable) {
            // Not known now: the sweep tries again in a minute.
            return;
        }

        if (! $offered) {
            $this->rows()->where('status', OutboxStatus::Pending)->update(['status' => OutboxStatus::Parked, 'updated_at' => now()]);

            return;
        }

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $rows = $this->due();
            if ($rows->isEmpty() || ! $this->send($cdp, $captures, $rows)) {
                return;
            }
        }
    }

    /**
     * The Tenant's rows due now that no earlier row of their order holds back, oldest first.
     *
     * @return Collection<int, CdpOutboxRow>
     */
    private function due(): Collection
    {
        return $this->rows()
            ->where('status', OutboxStatus::Pending)
            ->where('next_attempt_at', '<=', now())
            ->whereNotExists(fn (QueryBuilder $earlier) => $earlier->from('cdp_outbox as earlier')
                ->whereColumn('earlier.order_id', 'cdp_outbox.order_id')
                ->whereColumn('earlier.id', '<', 'cdp_outbox.id')
                ->where(fn (QueryBuilder $holding) => $holding
                    ->whereIn('earlier.status', [OutboxStatus::Parked->value, OutboxStatus::Failed->value])
                    ->orWhere(fn (QueryBuilder $waiting) => $waiting->where('earlier.status', OutboxStatus::Pending->value)->where('earlier.next_attempt_at', '>', now()))))
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();
    }

    /**
     * Sends one batch and files each row by its result; false when the CDP gave none (the rows wait).
     *
     * @param  Collection<int, CdpOutboxRow>  $rows
     */
    private function send(CdpClient $cdp, MemberCaptures $captures, Collection $rows): bool
    {
        $events = $rows->map(fn (CdpOutboxRow $row) => $this->envelope($row, $captures))->values()->all();
        $key = 'pos-events:'.hash('sha256', json_encode(['events' => $events], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        try {
            $results = $cdp->sendEvents($this->tenantId, $events, $key, (string) Str::uuid7());
        } catch (CdpUnavailable $exception) {
            $this->postpone($rows, $exception, $captures);

            return false;
        } catch (CdpRefused $exception) {
            if ($exception->status === 403) {
                $this->file($rows, OutboxStatus::Parked, "{$exception->status} {$exception->errorCode}");
            } else {
                Log::error('The CDP refused a batch of events', ['tenant_id' => $this->tenantId, 'cdp_status' => $exception->status, 'cdp_code' => $exception->errorCode, 'events' => $rows->count()]);
                $this->file($rows, OutboxStatus::Failed, "{$exception->status} {$exception->errorCode}");
            }

            return false;
        }

        $byIndex = array_column($results, null, 'index');
        foreach ($rows->values() as $index => $row) {
            $result = $byIndex[$index] ?? null;
            $status = is_array($result) ? ($result['status'] ?? null) : null;

            if ($status === 'accepted' || $status === 'duplicate') {
                $row->forceFill(['status' => OutboxStatus::Delivered, 'delivered_at' => now(), 'last_error' => null])->save();
            } elseif ($status === 'rejected') {
                $code = is_string($result['code'] ?? null) ? $result['code'] : 'unknown';
                // The error paths only: a message could repeat a value.
                Log::error('The CDP rejected an event', ['tenant_id' => $this->tenantId, 'event_id' => $row->event_id, 'event_type' => $row->event_type, 'order_id' => $row->order_id, 'cdp_code' => $code, 'errors' => array_keys(is_array($result['errors'] ?? null) ? $result['errors'] : [])]);
                $row->forceFill(['status' => OutboxStatus::Rejected, 'last_error' => "rejected {$code}"])->save();
            } else {
                Log::error('The CDP gave no result for an event', ['tenant_id' => $this->tenantId, 'event_id' => $row->event_id]);
                $this->postpone(new Collection([$row]), new CdpUnavailable('No result for the event.'), $captures);

                continue;
            }

            $this->forgetCapture($row, $captures);
        }

        return true;
    }

    /**
     * The event as the CDP takes it (its envelope.schema.json), a capture's personal data merged in.
     *
     * @return array<string, mixed>
     */
    private function envelope(CdpOutboxRow $row, MemberCaptures $captures): array
    {
        $data = $row->payload;
        $capture = self::captureOf($row);

        if ($capture !== null) {
            $kept = $captures->find($this->tenantId, $row->order_id, $capture);
            if ($kept === null) {
                Log::warning('An OrderCompleted\'s capture is gone: sent as a walk-in', ['tenant_id' => $this->tenantId, 'event_id' => $row->event_id, 'order_id' => $row->order_id]);
            }
            $data['member'] = $kept === null ? null : array_filter([
                'phone' => $kept->phone,
                'first_name' => $kept->first_name,
                'email' => $kept->email,
                'consent' => $kept->consent,
                'asked_by' => ['pos_staff_id' => $kept->asked_by],
            ], fn (mixed $value) => $value !== null);
        }

        return [
            'event_id' => $row->event_id,
            'event_type' => $row->event_type,
            'event_version' => 1,
            'tenant_id' => (string) $this->tenantId,
            'occurred_at' => Time::format($row->occurred_at),
            'producer' => 'genie-pos',
            'data' => $data,
        ];
    }

    /**
     * Each row tries again later; one queued 7 days ago is given up.
     *
     * @param  Collection<int, CdpOutboxRow>  $rows
     */
    private function postpone(Collection $rows, CdpUnavailable $exception, MemberCaptures $captures): void
    {
        $error = $exception->status === null ? 'unavailable' : "{$exception->status} unavailable";

        foreach ($rows as $row) {
            $attempts = $row->attempts + 1;

            if ($row->give_up_at->lte(now())) {
                Log::critical('Gave up sending an event to the CDP after 7 days', ['tenant_id' => $this->tenantId, 'event_id' => $row->event_id, 'event_type' => $row->event_type, 'order_id' => $row->order_id, 'attempts' => $attempts]);
                $row->forceFill(['status' => OutboxStatus::Failed, 'attempts' => $attempts, 'last_error' => $error])->save();
                $this->forgetCapture($row, $captures);

                continue;
            }

            $wait = Backoff::seconds($attempts, $exception->retryAfter);
            $row->forceFill(['attempts' => $attempts, 'next_attempt_at' => now()->addSeconds($wait), 'last_error' => $error])->save();
        }
    }

    /** @param  Collection<int, CdpOutboxRow>  $rows */
    private function file(Collection $rows, OutboxStatus $status, string $error): void
    {
        CdpOutboxRow::query()->withoutGlobalScope('tenant')->whereKey($rows->modelKeys())->update(['status' => $status, 'last_error' => $error, 'updated_at' => now()]);
    }

    /** A capture the CDP has (or never will), unless a later event of the order still carries it. */
    private function forgetCapture(CdpOutboxRow $row, MemberCaptures $captures): void
    {
        $capture = self::captureOf($row);
        if ($capture === null) {
            return;
        }

        $needed = $this->rows()
            ->where('order_id', $row->order_id)
            ->whereKeyNot($row->id)
            ->whereIn('status', [OutboxStatus::Pending, OutboxStatus::Parked])
            ->where('payload->member->capture', $capture)
            ->exists();

        if (! $needed) {
            MemberCapture::query()->withoutGlobalScope('tenant')->where(['tenant_id' => $this->tenantId, 'order_id' => $row->order_id, 'command_id' => $capture])->delete();
        }
    }

    /** The MemberCaptured an OrderCompleted's member is, if a capture. */
    private static function captureOf(CdpOutboxRow $row): ?string
    {
        $capture = $row->event_type === 'OrderCompleted' ? ($row->payload['member']['capture'] ?? null) : null;

        return is_string($capture) ? $capture : null;
    }

    /** @return Builder<CdpOutboxRow> */
    private function rows(): Builder
    {
        return CdpOutboxRow::query()->withoutGlobalScope('tenant')->where('cdp_outbox.tenant_id', $this->tenantId);
    }
}
