<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\ReachHistory;
use Carbon\CarbonImmutable;

/**
 * The Reachable Members page (CDP v1.1 `reachable-members.html`, gaps W6 MB-25): the Members a Campaign could reach at
 * the end of each day, as the warehouse replays them from the consent history, beside Total Members (the stage
 * history's, as the Total Members page counts them), then by broadcast channel. A headcount: read on the period's last
 * day, against the day before the period, and each point of the line on its last day. Totals only, never a Member.
 *
 * Broadcast channels are SMS, WhatsApp, and app push for a Tenant with the Mobile App; without it push reaches no one.
 * Counted by consent, as the Campaign builder's Reach counts SMS and WhatsApp: whether a number is on WhatsApp is known
 * only as a message goes out. A Member can be on several, so the channels add up to more than the reachable.
 */
final readonly class ReachableMembers
{
    public function __construct(private ReachHistory $reach, private LifecycleHistory $lifecycle) {}

    /**
     * @return array{series: array{reachable: list<int|null>, total: list<int|null>}, previous: list<int|null>|null, now: int, before: int|null, breakdown: array{channel: list<array{key: string, now: int, before: int|null}>}}
     *
     * @throws TenantNotSet
     */
    public function read(Period $period, bool $push): array
    {
        $previous = $period->previous();
        [$from, $to] = $period->span();
        $from = $from->subDay();
        // Without the Mobile App push reaches no one: a Member on push alone is not reachable.
        $pushes = $push ? 'true' : 'false';
        $reaches = $this->reach->daily()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('business_date')
            ->selectRaw(<<<SQL
                business_date,
                coalesce(sum(members) filter (where sms or whatsapp or (push and {$pushes})), 0) as reachable,
                coalesce(sum(members) filter (where sms), 0) as sms,
                coalesce(sum(members) filter (where whatsapp), 0) as whatsapp,
                coalesce(sum(members) filter (where push), 0) as push
                SQL)
            ->get()
            ->keyBy('business_date');
        $totals = $this->lifecycle->daily()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('business_date')
            ->selectRaw('business_date, sum(members) as members')
            ->pluck('members', 'business_date')
            ->map(fn (mixed $members): int => (int) $members);

        $on = fn (CarbonImmutable $day, string $figure): int => (int) ($reaches->get($day->toDateString())?->{$figure} ?? 0);
        $reachable = fn (CarbonImmutable $day): int => $on($day, 'reachable');

        $trend = $period->trend();
        $dayBefore = $period->dayBefore();
        $channels = $push ? ReachHistory::CHANNELS : array_values(array_diff(ReachHistory::CHANNELS, ['push']));

        return [
            'series' => [
                'reachable' => $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): int => $reachable($to)),
                'total' => $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): int => (int) $totals->get($to->toDateString(), 0)),
            ],
            'previous' => $previous === null ? null : $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): int => $reachable($to), previous: true),
            'now' => $reachable($period->end),
            'before' => $dayBefore === null ? null : $reachable($dayBefore),
            'breakdown' => [
                'channel' => array_map(fn (string $channel): array => [
                    'key' => $channel,
                    'now' => $on($period->end, $channel),
                    'before' => $dayBefore === null ? null : $on($dayBefore, $channel),
                ], $channels),
            ],
        ];
    }
}
