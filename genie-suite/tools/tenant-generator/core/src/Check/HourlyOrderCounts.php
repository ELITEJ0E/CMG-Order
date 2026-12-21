<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Check;

use Genie\TenantGenerator\Core\Format\GenieIds;
use Genie\TenantGenerator\Core\Format\Reader;

/**
 * How many completed orders a Demo Tenant has per outlet, business date and hour, as each app's demo-tenant:check
 * expects to find them after loading. Each app counts by its own hour: the Dashboard's genie source by the hour an
 * order was placed (else completed), the CDP by the hour it completed, since pos_orders has no placed time. The hour
 * is read in the order's own offset (+08:00 in Malaysia), never the machine's time zone.
 *
 * Counts are keyed by key(): "{outlet_id}|{business_date}|{hour}", the outlet ID as GenieIds gives it. Read only from a
 * Reader that has verified.
 *
 * A Demo runs through today, but the Dashboard's loads take only the orders completed by the time they run. With
 * byPlacedHour()'s $completedThrough, an order counts only if its completed_at (in its own offset) is at or before that instant: the
 * orders a load up to then holds. Null counts every order.
 */
final class HourlyOrderCounts
{
    /** The key of one cell: an outlet's ID, a business date YYYY-MM-DD and an hour 0–23. */
    public static function key(string $outletId, string $businessDate, int $hour): string
    {
        return "{$outletId}|{$businessDate}|{$hour}";
    }

    /**
     * A key's parts.
     *
     * @return array{outlet_id: string, business_date: string, hour: int}
     */
    public static function parts(string $key): array
    {
        $parts = explode('|', $key);
        if (count($parts) !== 3) {
            throw new \InvalidArgumentException("'{$key}' is not an hourly cell's key (outlet_id|business_date|hour)");
        }

        return ['outlet_id' => $parts[0], 'business_date' => $parts[1], 'hour' => (int) $parts[2]];
    }

    /**
     * Completed orders by the hour of `placed_at`, else `completed_at`: the Dashboard's hourly mart.
     *
     * @return array<string, int> by key()
     */
    public static function byPlacedHour(Reader $reader, ?\DateTimeImmutable $completedThrough = null): array
    {
        return self::count($reader, static fn (array $order): ?string => $order['placed_at'] ?? $order['completed_at'], false, null, $completedThrough);
    }

    /**
     * Completed orders by the hour of `completed_at`: the CDP's pos_orders, and with $customersOnly (orders with a
     * customer_ref, the CDP's Members) through $throughDate (business_date on or before it), its Members' hourly mart.
     *
     * @return array<string, int> by key()
     */
    public static function byCompletedHour(Reader $reader, bool $customersOnly, ?string $throughDate): array
    {
        return self::count($reader, static fn (array $order): ?string => $order['completed_at'], $customersOnly, $throughDate, null);
    }

    /**
     * Expected counts against actual ones.
     *
     * @param  array<string, int>  $expected  by key()
     * @param  array<string, int>  $actual  by key()
     */
    public static function compare(array $expected, array $actual): Comparison
    {
        $keys = array_keys($expected + $actual);
        usort($keys, strnatcmp(...));

        $mismatches = [];
        foreach ($keys as $key) {
            $want = (int) ($expected[$key] ?? 0);
            $got = (int) ($actual[$key] ?? 0);
            if ($want !== $got) {
                $mismatches[] = [$key, $want, $got];
            }
        }

        return new Comparison(count($keys), (int) array_sum($expected), (int) array_sum($actual), $mismatches);
    }

    /**
     * @param  \Closure(array<string, mixed>): ?string  $timeOf  the timestamp whose hour counts
     * @return array<string, int>
     */
    private static function count(Reader $reader, \Closure $timeOf, bool $customersOnly, ?string $throughDate, ?\DateTimeImmutable $completedThrough): array
    {
        $outlets = [];
        foreach ($reader->outlets() as $outlet) {
            $outlets[$outlet['outlet_ref']] = GenieIds::outletId($outlet['name']);
        }

        $counts = [];
        foreach ($reader->orders() as $order) {
            if ($order['status'] !== 'completed'
                || ($customersOnly && $order['customer_ref'] === null)
                || ($throughDate !== null && $order['business_date'] > $throughDate)
                || ($completedThrough !== null && self::time((string) $order['completed_at']) > $completedThrough)) {
                continue;
            }
            $key = self::key($outlets[$order['outlet_ref']], $order['business_date'], (int) self::time((string) $timeOf($order))->format('G'));
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /** An ISO 8601 timestamp, in its own offset (so its hour is the hour written). */
    private static function time(string $timestamp): \DateTimeImmutable
    {
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $timestamp);
        if ($time === false) {
            throw new \InvalidArgumentException("'{$timestamp}' is not a timestamp YYYY-MM-DDTHH:MM:SS±HH:MM");
        }

        return $time;
    }
}
