<?php

namespace App\Http\Api;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * How the APIs write a moment: RFC 3339 in UTC, to the millisecond, as GET /time does.
 */
final class Timestamp
{
    public static function format(DateTimeInterface $moment): string
    {
        return Carbon::instance($moment)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function nullable(?DateTimeInterface $moment): ?string
    {
        return $moment === null ? null : self::format($moment);
    }
}
