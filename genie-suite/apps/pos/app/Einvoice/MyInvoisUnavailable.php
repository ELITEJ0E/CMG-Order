<?php

namespace App\Einvoice;

use RuntimeException;
use Throwable;

/**
 * MyInvois left no usable answer (B14a): unreachable, a timeout, a 5xx, a 429 (with its `Retry-After`), a 401 again
 * after a fresh token, or not configured. `unanswered` when the request may have reached LHDN with no answer back (a
 * submission then may have been taken: look it up before sending it again).
 */
final class MyInvoisUnavailable extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
        public readonly bool $unanswered = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
