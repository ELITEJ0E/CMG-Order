<?php

namespace App\Cdp;

use RuntimeException;
use Throwable;

/**
 * The CDP gave no answer the POS can use, for now: unreachable, too slow, failing (5xx), rate limiting (429), or
 * refusing the POS's token even after a fresh one. The till falls back to a capture; the outbox backs off and tries
 * again. The message names a status or a cause, never a body.
 */
final class CdpUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, public readonly ?int $retryAfter = null, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
