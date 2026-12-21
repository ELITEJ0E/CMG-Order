<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * A command's payload, typed. Each command reads its own payload strictly (PayloadReader) and has a JSON Schema of
 * its type's name in resources/contracts/sync/commands; CommandTypes lists them all.
 */
interface Command
{
    /** The envelope's `type`, as `LinesAdded`. */
    public static function type(): string;

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws CommandRejected `invalid_command`
     */
    public static function fromPayload(array $payload): static;
}
