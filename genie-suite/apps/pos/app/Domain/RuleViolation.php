<?php

declare(strict_types=1);

namespace App\Domain;

use DomainException;

/**
 * A broken POS rule. Every subclass has a stable snake_case code: the APIs answer with it, and the shared JSON cases
 * in resources/contracts/rules name it under "error", so a client in any language can match on the same codes.
 */
abstract class RuleViolation extends DomainException
{
    abstract public function errorCode(): string;
}
