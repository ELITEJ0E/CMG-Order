<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\RuleViolation;

/**
 * A command that cannot be applied, with its code; for a malformed one, the problems by JSON path
 * (`payload.lines.0.quantity` => what is wrong).
 */
final class CommandRejected extends RuleViolation
{
    /** @param  array<string, string>  $problems */
    public function __construct(public readonly RejectionCode $reason, string $message = '', public readonly array $problems = [])
    {
        parent::__construct($message !== '' ? $message : $reason->message());
    }

    public static function because(RejectionCode $code, string $message = ''): self
    {
        return new self($code, $message);
    }

    /** @param  array<string, string>  $problems */
    public static function malformed(array $problems): self
    {
        return new self(RejectionCode::InvalidCommand, RejectionCode::InvalidCommand->message(), $problems);
    }

    public function errorCode(): string
    {
        return $this->reason->value;
    }
}
