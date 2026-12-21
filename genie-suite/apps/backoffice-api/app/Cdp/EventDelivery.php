<?php

declare(strict_types=1);

namespace App\Cdp;

use App\Models\CdpEvent;
use Carbon\CarbonImmutable;
use Genie\Shared\Cdp\PosEvents;
use Genie\Shared\Enums\CdpEventStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Sends the events owed to Genie's CDP (`cdp_events`) to POST /events, each to
 * the Tenant it was recorded for, in batches of at most 100 per Tenant (the POS
 * contract's §4.1). The CDP's `202` answers for each event:
 *
 *   accepted, duplicate  → sent
 *   rejected             → rejected, its code and errors kept; not tried again
 *                          (a bug on one side), unless `cdp:deliver --all`
 *   anything else        → pending, tried again after the Backoff: no answer, a
 *                          status other than 202, or no result for the event
 *
 * Each event goes out as it was recorded, under its own `event_id`, which the
 * CDP stores once: sending it again never counts it twice.
 *
 * An order's follow-up events (OrderVoided, OrderRefunded, which the portal
 * records) go only once the CDP has its OrderCompleted (`sent`): the CDP fails
 * a void or refund for an order it doesn't have yet, after about 20 minutes of
 * retries. Until then they wait, untouched (no try counted), and go in the
 * first run after their completion is sent.
 */
final class EventDelivery
{
    /** The CDP's most events in one POST /events. */
    private const BATCH = 100;

    public function __construct(private readonly CdpClient $cdp)
    {
    }

    /**
     * Sends the pending events that are due, and with `$rejected` the rejected
     * ones too (after a fix), in two passes: the due completions first, then the
     * due follow-ups whose order's completion is sent now. The follow-ups still
     * waiting for their completion are counted as `waiting`.
     *
     * @return array{sent: int, rejected: int, pending: int, waiting: int}
     */
    public function due(bool $rejected = false): array
    {
        $counts = ['sent' => 0, 'rejected' => 0, 'pending' => 0, 'waiting' => 0];
        $send = function (Collection $events) use (&$counts): void {
            foreach ($this->send($events) as $status => $count) {
                $counts[$status] += $count;
            }
        };

        $this->dueQuery($rejected)->where('event_type', PosEvents::COMPLETED)->chunkById(self::BATCH, $send);
        $this->dueQuery($rejected)->where('event_type', '!=', PosEvents::COMPLETED)->whereExists($this->completionSent(...))
            ->chunkById(self::BATCH, $send);
        $counts['waiting'] = $this->dueQuery($rejected)->where('event_type', '!=', PosEvents::COMPLETED)
            ->whereNotExists($this->completionSent(...))->count();

        return $counts;
    }

    /** @return Builder<CdpEvent> the pending events that are due, and with `$rejected` the rejected ones */
    private function dueQuery(bool $rejected): Builder
    {
        return CdpEvent::query()->where(function ($query) use ($rejected): void {
            $query->where(fn ($due) => $due->where('status', CdpEventStatus::Pending)->where('next_attempt_at', '<=', CarbonImmutable::now()));
            if ($rejected) {
                $query->orWhere('status', CdpEventStatus::Rejected);
            }
        });
    }

    /** The event's order has its OrderCompleted sent: a subquery for (not) exists. */
    private function completionSent(QueryBuilder $query): void
    {
        $query->from('cdp_events as completion')
            ->whereColumn('completion.order_id', 'cdp_events.order_id')
            ->where('completion.event_type', PosEvents::COMPLETED)
            ->where('completion.status', CdpEventStatus::Sent);
    }

    /**
     * Sends these events now, one POST per Tenant, and records the CDP's answer
     * for each.
     *
     * @param  Collection<int, CdpEvent>  $events  at most 100
     * @return array{sent: int, rejected: int, pending: int}
     */
    public function send(Collection $events): array
    {
        $counts = ['sent' => 0, 'rejected' => 0, 'pending' => 0];

        foreach ($events->groupBy('tenant_id') as $tenant => $batch) {
            $batch = $batch->values();
            try {
                $response = $this->cdp->post((string) $tenant, 'events', ['events' => $batch->pluck('payload')->all()]);
            } catch (Throwable $e) {
                report($e);
                $response = null;
            }
            $results = $this->results($response);

            foreach ($batch as $i => $event) {
                $result = $results[$i] ?? null;
                $status = match ($result['status'] ?? null) {
                    'accepted', 'duplicate' => $this->sent($event),
                    'rejected' => $this->rejected($event, $result),
                    default => $this->later($event, $response),
                };
                $counts[$status->value]++;
            }
        }

        return $counts;
    }

    /**
     * The CDP's result for each event of a batch, by its index in the batch.
     *
     * @return array<int, array<string, mixed>>
     */
    private function results(?Response $response): array
    {
        if ($response?->status() !== 202) {
            return [];
        }

        $results = [];
        foreach ((array) $response->json('results', []) as $position => $result) {
            if (is_array($result)) {
                $results[(int) ($result['index'] ?? $position)] = $result;
            }
        }

        return $results;
    }

    private function sent(CdpEvent $event): CdpEventStatus
    {
        $now = CarbonImmutable::now();
        CdpEvent::query()->whereKey($event->id)->update([
            'status' => CdpEventStatus::Sent,
            'attempts' => $event->attempts + 1,
            'last_error' => null,
            'next_attempt_at' => null,
            'sent_at' => $now,
        ]);

        return CdpEventStatus::Sent;
    }

    /** @param  array<string, mixed>  $result */
    private function rejected(CdpEvent $event, array $result): CdpEventStatus
    {
        $error = ['code' => $result['code'] ?? null, 'errors' => $result['errors'] ?? null];
        // Never over an answer that sent it (another try at the same time).
        CdpEvent::query()->whereKey($event->id)->where('status', '!=', CdpEventStatus::Sent)->update([
            'status' => CdpEventStatus::Rejected,
            'attempts' => $event->attempts + 1,
            'last_error' => json_encode($error),
            'next_attempt_at' => null,
        ]);

        logger()->error('The CDP rejected an event', [
            'event_id' => $event->event_id,
            'event_type' => $event->event_type,
            'order_id' => $event->payload['data']['pos_order_id'] ?? null,
        ] + $error);

        return CdpEventStatus::Rejected;
    }

    private function later(CdpEvent $event, ?Response $response): CdpEventStatus
    {
        $now = CarbonImmutable::now();
        $attempts = $event->attempts + 1;
        $error = ['status' => $response?->status(), 'code' => $response?->json('code')];
        // Never over an answer that sent it (another try at the same time).
        CdpEvent::query()->whereKey($event->id)->where('status', '!=', CdpEventStatus::Sent)->update([
            'status' => CdpEventStatus::Pending,
            'attempts' => $attempts,
            'last_error' => json_encode($error),
            'next_attempt_at' => Backoff::after($attempts, $now),
        ]);

        logger()->warning('The CDP did not take an event; it will be sent again', [
            'event_id' => $event->event_id,
            'attempts' => $attempts,
        ] + $error);

        return CdpEventStatus::Pending;
    }
}
