<?php

namespace App\Outbox;

/**
 * How long an outbox row waits after a failed attempt: 60 seconds doubled each attempt, at most an hour, or the far
 * side's `Retry-After` when that is longer (B11's rule, shared with B14a's MyInvois outbox).
 */
final class Backoff
{
    public const int FIRST = 60;

    public const int MAX = 3600;

    /** The seconds to wait after the attempt numbered `$attempts` (from 1). */
    public static function seconds(int $attempts, ?int $retryAfter = null): int
    {
        return max(min(self::FIRST * 2 ** (max($attempts, 1) - 1), self::MAX), $retryAfter ?? 0);
    }
}
