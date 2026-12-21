<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Staff\Permission;
use DateTimeImmutable;

/**
 * One change a device made, as it sends it (resources/contracts/sync/envelope.schema.json): the same envelope for
 * every command, with the command's own fields in `payload` (CommandTypes reads them).
 *
 * - `command_id`: a UUIDv7 the device makes, the command's idempotency key;
 * - `sequence`: the device's count of its commands, from 1 with no gaps;
 * - `type`: the command, as `LinesAdded`;
 * - `occurred_at`: the device's clock, RFC 3339 with its offset (a device checks its skew with `GET /time`);
 * - `staff_id`: who did it, signed in by PIN on the device;
 * - `approval`: a manager's approval of a gated action, or null.
 */
final readonly class CommandEnvelope
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public string $commandId,
        public int $sequence,
        public string $type,
        public DateTimeImmutable $occurredAt,
        public string $staffId,
        public ?Approval $approval,
        public array $payload,
    ) {}

    /**
     * The envelope of a command as decoded from JSON.
     *
     * @throws CommandRejected `invalid_command`
     */
    public static function fromArray(mixed $command): self
    {
        $reader = PayloadReader::of($command);
        $commandId = $reader->uuid7('command_id');
        $sequence = $reader->int('sequence', 1, PHP_INT_MAX);
        $type = $reader->string('type', 50, 1);
        $occurredAt = $reader->timestamp('occurred_at');
        $staffId = $reader->uuid('staff_id');
        $approval = $reader->object('approval', nullable: true);
        $approvedBy = $approval?->uuid('staff_id');
        $permission = $approval?->oneOf('permission', array_map(fn (Permission $permission) => $permission->value, Permission::cases()));
        $payload = $reader->fields('payload');
        $reader->finish();

        return new self(
            $commandId,
            $sequence,
            $type,
            $occurredAt,
            $staffId,
            $approval === null ? null : new Approval((string) $approvedBy, Permission::from((string) $permission)),
            $payload,
        );
    }
}
