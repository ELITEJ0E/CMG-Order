<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use Carbon\CarbonImmutable;

/**
 * The Acquisition Funnel's page (CDP hi-fi v1.0 `acquisition-funnel.html`; HITL 3 group A, A2): how many customers the
 * brand gets to know and where it loses them. The period's orders, those that carried a Member (Member Share of Orders,
 * the rate the funnel exists for) and the Members behind them, each against the period before; then Member Share of
 * Orders by outlet and by order channel, to find where to fix it. With the Mobile App the funnel ends with the App
 * Users among those Members, and App Use is ranked the same way (HITL 14). Totals only, never a Member.
 */
final readonly class AcquisitionFunnel
{
    /** The parts Member Share of Orders and App Use are ranked by, in the prototype's tab order. */
    public const PARTS = ['outlet', 'channel'];

    public function __construct(
        private OrderSplit $orders,
        private AppUse $use,
    ) {}

    /**
     * @param  bool  $app  whether the Tenant has the Mobile App: without it there are no App Users and no App Use
     * @return array{
     *     steps: array{now: array{orders: int, memberOrders: int, members: int, appUsers: int|null}, before: array{orders: int, memberOrders: int, members: int, appUsers: int|null}|null},
     *     breakdown: array<string, list<array{key: string, now: array{orders: int, memberOrders: int}, before: array{orders: int, memberOrders: int}|null}>>,
     *     appUse: array<string, list<array{key: string, now: array{members: int, appUsers: int}, before: array{members: int, appUsers: int}|null}>>|null
     * }
     *
     * @throws TenantNotSet
     */
    public function read(Period $period, bool $app): array
    {
        $previous = $period->previous();
        $dates = [$period->start(), $period->end];

        return [
            'steps' => [
                'now' => $this->steps($app, ...$dates),
                'before' => $previous === null ? null : $this->steps($app, ...$previous),
            ],
            'breakdown' => $this->ranked(
                fn (string $part, CarbonImmutable $from, CarbonImmutable $to): array => $this->orders->by($part, $from, $to),
                fn (?array $split): array => ['orders' => $split['orders'] ?? 0, 'memberOrders' => $split['memberOrders'] ?? 0],
                $dates,
                $previous,
            ),
            'appUse' => $app ? $this->ranked(
                fn (string $part, CarbonImmutable $from, CarbonImmutable $to): array => $this->use->by($part, $from, $to),
                fn (?array $use): array => ['members' => $use['members'] ?? 0, 'appUsers' => $use['appUsers'] ?? 0],
                $dates,
                $previous,
            ) : null,
        ];
    }

    /**
     * @return array{orders: int, memberOrders: int, members: int, appUsers: int|null}
     *
     * @throws TenantNotSet
     */
    private function steps(bool $app, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $totals = $this->orders->totals($from, $to);
        $people = $this->use->totals($from, $to);

        return [
            'orders' => $totals['orders'],
            'memberOrders' => $totals['memberOrders'],
            'members' => $people['members'],
            'appUsers' => $app ? $people['appUsers'] : null,
        ];
    }

    /**
     * Each part's figures now and in the period before, every part either has, keyed by part.
     *
     * @template T of array
     * @template R of array
     *
     * @param  callable(string, CarbonImmutable, CarbonImmutable): array<string|int, T>  $read
     * @param  callable(T|null): R  $pair
     * @param  array{CarbonImmutable, CarbonImmutable}  $dates
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $previous
     * @return array<string, list<array{key: string, now: R, before: R|null}>>
     *
     * @throws TenantNotSet
     */
    private function ranked(callable $read, callable $pair, array $dates, ?array $previous): array
    {
        return array_combine(self::PARTS, array_map(function (string $part) use ($read, $pair, $dates, $previous): array {
            $now = $read($part, ...$dates);
            $before = $previous === null ? null : $read($part, ...$previous);
            $keys = array_unique([...array_keys($now), ...array_keys($before ?? [])]);

            return array_values(array_map(fn (string|int $key): array => [
                'key' => (string) $key,
                'now' => $pair($now[$key] ?? null),
                'before' => $before === null ? null : $pair($before[$key] ?? null),
            ], $keys));
        }, self::PARTS));
    }
}
