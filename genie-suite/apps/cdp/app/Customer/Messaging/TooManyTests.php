<?php

namespace App\Customer\Messaging;

use RuntimeException;

/**
 * A staff user has sent their hour's test SMS (slice 9, D13).
 */
final class TooManyTests extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many test SMS this hour.');
    }
}
