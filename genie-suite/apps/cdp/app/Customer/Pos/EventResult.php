<?php

namespace App\Customer\Pos;

/**
 * What intake did with one event of a batch (contract §4.1): stored it (`accepted`), recognised its `event_id`
 * (`duplicate`), or refused it with a code (`rejected`). A rejected event is a bug in the producer, and retrying it
 * gives the same answer.
 */
final readonly class EventResult
{
    /**
     * @param  'accepted'|'duplicate'|'rejected'  $status
     * @param  array<string, list<string>>|null  $errors  for schema_invalid: what is wrong, by JSON pointer
     */
    private function __construct(
        public int $index,
        public ?string $eventId,
        public string $status,
        public ?string $code = null,
        public ?array $errors = null,
    ) {}

    public static function accepted(int $index, string $eventId): self
    {
        return new self($index, $eventId, 'accepted');
    }

    public static function duplicate(int $index, string $eventId): self
    {
        return new self($index, $eventId, 'duplicate');
    }

    /**
     * @param  'schema_invalid'|'tenant_mismatch'|'unsupported_event'  $code
     * @param  array<string, list<string>>|null  $errors
     */
    public static function rejected(int $index, ?string $eventId, string $code, ?array $errors = null): self
    {
        return new self($index, $eventId, 'rejected', $code, $errors);
    }

    /**
     * @return array{index: int, event_id: string|null, status: string, code?: string, errors?: array<string, list<string>>}
     */
    public function toArray(): array
    {
        return array_filter([
            'index' => $this->index,
            'event_id' => $this->eventId,
            'status' => $this->status,
            'code' => $this->code,
            'errors' => $this->errors,
        ], fn (mixed $value, string $key): bool => $value !== null || $key === 'event_id', ARRAY_FILTER_USE_BOTH);
    }
}
