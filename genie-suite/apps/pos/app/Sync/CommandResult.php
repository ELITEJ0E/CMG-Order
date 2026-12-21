<?php

namespace App\Sync;

/**
 * The server's answer to one command of a batch.
 */
final readonly class CommandResult
{
    /** @param  array<string, string>  $problems */
    public function __construct(
        public string $commandId,
        public int $sequence,
        public CommandOutcome $status,
        public ?string $code = null,
        public ?string $message = null,
        public array $problems = [],
        public ?CommandStatus $originalStatus = null,
    ) {}
}
