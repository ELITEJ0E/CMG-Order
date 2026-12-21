<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use App\Domain\RuleViolation;

final class InvalidPin extends RuleViolation
{
    private function __construct(public readonly PinError $error)
    {
        parent::__construct($error->message());
    }

    public static function because(PinError $error): self
    {
        return new self($error);
    }

    public function errorCode(): string
    {
        return $this->error->value;
    }
}
