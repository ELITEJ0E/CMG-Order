<?php

namespace App\Customer\Pos;

use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;

/**
 * The CDP's intake of POS Events, for the current Tenant, whatever carried them: Genie POS's `POST /events` today, a
 * broker consumer if Genie POS moves to one (slice 5, D8), and the Mini Program Backend's `POST /consumer/events`
 * (ADR-029).
 *
 * Each event's envelope and `data` are checked against the contract's JSON Schemas, and against what its producer
 * may report: only the producer the caller authenticated as, and only its own orders. The valid ones are stored in
 * one transaction, once per `event_id`, and each new one queues a ProcessPosEvent job in the same transaction: the
 * Customer API's queue keeps its jobs in its own database, so an event and its job are stored together or not at
 * all. So when this returns, every accepted event is stored durably with its job, and a repeat is recognised for as
 * long as the inbox keeps its row.
 */
final class AcceptPosEvents
{
    public const MAX_BATCH = 100;

    public function __construct(private readonly PosEventSchemas $schemas, private readonly CurrentTenant $tenant) {}

    /**
     * @param  list<mixed>  $events  as decoded from JSON, with objects for JSON objects (json_decode's default)
     * @param  Producer  $producer  the caller
     * @return list<EventResult> one per event, in order
     */
    public function handle(array $events, Producer $producer): array
    {
        $tenantId = $this->tenant->id();
        $results = [];
        $rows = [];

        foreach (array_values($events) as $index => $event) {
            $rejection = $this->rejection($event, $tenantId, $producer);

            if ($rejection !== null) {
                $results[$index] = EventResult::rejected($index, self::eventId($event), ...$rejection);

                continue;
            }

            $eventId = (string) self::eventId($event);

            if (isset($rows[$eventId])) {
                $results[$index] = EventResult::duplicate($index, $eventId);

                continue;
            }

            $rows[$eventId] = ['index' => $index, 'row' => [
                'tenant_id' => $tenantId,
                'event_id' => $eventId,
                'event_type' => $event->event_type,
                'event_version' => $event->event_version,
                'occurred_at' => $event->occurred_at,
                'payload' => json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'status' => PosEventStatus::Pending->value,
                'received_at' => now(),
            ]];
        }

        if ($rows === []) {
            return array_values($results);
        }

        CustomerDatabase::transaction(function () use ($rows, $tenantId, &$results): void {
            $stored = CustomerDatabase::connection()->table('pos_events')
                ->insertOrIgnoreReturning(array_column($rows, 'row'), ['event_id'], ['tenant_id', 'event_id'])
                ->pluck('event_id')
                ->map(fn (string $id): string => strtolower($id))
                ->flip();

            foreach ($rows as $eventId => ['index' => $index]) {
                if ($stored->has($eventId)) {
                    $results[$index] = EventResult::accepted($index, $eventId);
                    ProcessPosEvent::dispatch($tenantId, $eventId);
                } else {
                    $results[$index] = EventResult::duplicate($index, $eventId);
                }
            }
        });

        ksort($results);

        return array_values($results);
    }

    /**
     * Why the event is refused, or null when it may be stored.
     *
     * @return array{0: 'schema_invalid'|'producer_mismatch'|'tenant_mismatch'|'unsupported_event', 1?: array<string, list<string>>}|null
     */
    private function rejection(mixed $event, int $tenantId, Producer $producer): ?array
    {
        $errors = $this->schemas->envelopeErrors($event);

        if ($errors !== []) {
            return ['schema_invalid', $errors];
        }

        if ($event->producer !== $producer->value) {
            return ['producer_mismatch'];
        }

        if ($event->tenant_id !== (string) $tenantId) {
            return ['tenant_mismatch'];
        }

        if (! $this->schemas->supports($event->event_type, $event->event_version)) {
            return ['unsupported_event'];
        }

        $errors = $this->schemas->dataErrors($event->event_type, $event->event_version, $event->data)
            ?: $producer->dataErrors($event->event_type, $event->data);

        return $errors === [] ? null : ['schema_invalid', $errors];
    }

    private static function eventId(mixed $event): ?string
    {
        $id = is_object($event) ? ($event->event_id ?? null) : null;

        return is_string($id) && Str::isUuid($id) ? strtolower($id) : null;
    }
}
