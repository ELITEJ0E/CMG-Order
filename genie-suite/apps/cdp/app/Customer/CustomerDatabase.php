<?php

namespace App\Customer;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * The Customer API's own database (ADR-025). Customer API code reaches it only through here and CustomerModel, so a
 * transaction or a query never lands on the CDP's database by default.
 */
final class CustomerDatabase
{
    /** The database connection, and the queue connection whose jobs live in the same database. */
    public const CONNECTION = 'customer';

    public static function connection(): ConnectionInterface
    {
        return DB::connection(self::CONNECTION);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function transaction(Closure $callback): mixed
    {
        return self::connection()->transaction($callback);
    }

    /**
     * Holds a lock on a key until the current transaction ends, so only one transaction at a time works on it. Callers
     * that lock several keys take them in a fixed order, or two of them may wait on each other.
     */
    public static function lockFor(string $key): void
    {
        self::connection()->select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }
}
