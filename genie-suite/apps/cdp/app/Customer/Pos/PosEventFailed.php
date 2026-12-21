<?php

namespace App\Customer\Pos;

use RuntimeException;

/**
 * Why a stored POS event cannot be applied, with a code for the inbox. A retryable failure may pass later, such as
 * a void that arrives before its order; any other is marked failed at once, for `pos-events:retry` after a fix.
 */
final class PosEventFailed extends RuntimeException
{
    public function __construct(public readonly string $failure, string $detail, public readonly bool $retryable = false)
    {
        parent::__construct($detail);
    }
}
