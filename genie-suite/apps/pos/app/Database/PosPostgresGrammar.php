<?php

namespace App\Database;

use Illuminate\Database\Query\Grammars\PostgresGrammar;

/**
 * Writes every time the app hands to the database as the instant it is: Laravel's default (`Y-m-d H:i:s`) drops the
 * offset, so Postgres read a device's `12:31:05+08:00` as `12:31:05Z`, eight hours late, and drops the fraction. With
 * the offset and the milliseconds kept, Eloquent's casts and the query builder's bindings both store the instant to
 * the millisecond. Milliseconds (`v`), not microseconds: `Time` and `Timestamp` truncate to the millisecond, and
 * Postgres would round microseconds into a `timestamptz(3)` column, leaving it 1 ms past its document (slice B16).
 */
final class PosPostgresGrammar extends PostgresGrammar
{
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.vP';
    }
}
