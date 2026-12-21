<?php

declare(strict_types=1);

namespace App\Domain\Split;

use App\Domain\RuleViolation;

final class InvalidSplit extends RuleViolation
{
    private function __construct(public readonly SplitError $error, string $message)
    {
        parent::__construct($message);
    }

    public static function because(SplitError $error, string $message): self
    {
        return new self($error, $message);
    }

    public function errorCode(): string
    {
        return $this->error->value;
    }
}
