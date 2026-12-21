<?php

namespace App\Campaigns\Http;

use App\Campaigns\CampaignFunnel;
use App\Campaigns\CampaignResult;
use App\Campaigns\PointWorth;
use App\Warehouse\CampaignFigures;
use App\Warehouse\CampaignResults;
use App\Warehouse\FactsAsOf;
use App\Warehouse\OutreachKey;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;

/**
 * Campaign Results as the pages show them (slice 11): from the warehouse, as of the last Closed Day (D9). The
 * warehouse is another database, so when it cannot be read the page still opens and says so. Points an offer gave are
 * valued at the programme's redemption rate as it is now (slice 13g, D19).
 */
final readonly class Results
{
    public function __construct(private CampaignResults $results, private PointWorth $points, private CampaignFigures $figures) {}

    /**
     * The Campaign page's figures (K6): its results; From Message to Order, whole and split by channel and by send, with
     * the sales and messaging cost of each; why its WhatsApp messages failed; and its trend, each day's figure as it
     * stood that day, from its first message, and its Goal Result.
     *
     * @param  (Closure(CampaignFunnel|null, string): (array<string, mixed>|null))|null  $goal  its Goal Result, given its funnel and the last Closed Day
     * @return array<string, mixed>
     */
    public function campaignPage(int $campaignId, int $upfrontCost = 0, ?Closure $goal = null): array
    {
        $senPerPoint = $this->points->sen();

        return $this->read(function (string $asOf) use ($campaignId, $senPerPoint, $upfrontCost, $goal): array {
            $key = OutreachKey::Campaign;
            $funnel = $this->figures->funnels([$campaignId])->get($campaignId);

            return [
                'result' => $this->results->forCampaign($campaignId)?->toArray($senPerPoint, $upfrontCost),
                'funnel' => $funnel?->toArray(),
                'goal' => $goal === null ? null : $goal($funnel, $asOf),
                'byChannel' => $this->split($key, $campaignId, 'channel'),
                'bySend' => $this->split($key, $campaignId, 'broadcast_id'),
                'failures' => $this->failures($key, $campaignId),
                'trend' => self::trend($this->figures->trend($key, $campaignId), $upfrontCost),
            ];
        });
    }

    /**
     * All Campaigns' figures (K7), all time, keyed by Campaign ID, for those with any: Members Messaged, Response Rate,
     * Vouchers Used and Opt-outs from the funnel; Attributable Sales, Total Cost and Overall ROI. A self-promote
     * Campaign sends nothing, so its sales are its credited orders' and its cost what they took off plus its Promotion
     * Spend, paid up front, as its page's trend counts them. Money in sen.
     *
     * @param  list<int>  $campaignIds
     * @param  array<int, int>  $selfPromote  each self-promote Campaign's Promotion Spend in sen (0 for none), by Campaign ID
     * @return array{asOf: string|null, unavailable: bool, byCampaign?: array<int, array{messaged: int|null, rate: float|null, used: int|null, optOuts: int|null, sales: int|null, cost: int, roi: float|null}>}
     */
    public function campaignList(array $campaignIds, array $selfPromote = []): array
    {
        $senPerPoint = $this->points->sen();

        return $this->read(function () use ($campaignIds, $selfPromote, $senPerPoint): array {
            $funnels = $this->figures->funnels($campaignIds);
            $results = $this->results->forCampaigns($campaignIds);
            $orders = $this->figures->orderTotals(array_keys($selfPromote));
            $byCampaign = [];

            foreach ($campaignIds as $id) {
                $funnel = $funnels->get($id);

                if (array_key_exists($id, $selfPromote)) {
                    $totals = $orders->get($id);
                    $upfront = $selfPromote[$id];

                    if ($totals === null && $upfront === 0) {
                        continue;
                    }

                    $cost = ($totals['discount'] ?? 0) + ($totals['cashPaid'] ?? 0) + $upfront;
                    $byCampaign[$id] = [
                        'messaged' => null,
                        'rate' => null,
                        'used' => $totals['orders'] ?? 0,
                        'optOuts' => null,
                        'sales' => $totals['sales'] ?? 0,
                        'cost' => $cost,
                        'roi' => CampaignResult::returnOn($totals['sales'] ?? 0, $cost),
                    ];

                    continue;
                }

                $result = $results->get($id);

                if ($funnel === null && $result === null) {
                    continue;
                }

                $byCampaign[$id] = [
                    'messaged' => $funnel?->messaged,
                    'rate' => $funnel?->responseRate(),
                    'used' => $funnel?->usedVoucher,
                    'optOuts' => $funnel?->optedOut,
                    'sales' => $result?->sales,
                    'cost' => (int) round($result?->cost($senPerPoint) ?? 0.0),
                    'roi' => $result?->roi($senPerPoint),
                ];
            }

            return ['byCampaign' => $byCampaign];
        });
    }

    /**
     * All Automations' figures this month (K8c), keyed by Automation ID, for those with any: Sent This Month (messages
     * that went out, on any channel), Response Rate (of the Members first messaged this month), and, over the runs
     * that went out this month, Attributable Sales, Total Cost and Overall ROI on CampaignResult's formula, as the
     * Campaigns list's. This month is the last Closed Day's, from the 1st to it. Money in sen.
     *
     * @param  list<int>  $automationIds
     * @return array{asOf: string|null, unavailable: bool, month?: array{from: string, until: string}, byAutomation?: array<int, array{sent: int, rate: float|null, sales: int|null, cost: int, roi: float|null}>}
     */
    public function automationList(array $automationIds): array
    {
        $senPerPoint = $this->points->sen();

        return $this->read(function (string $asOf) use ($automationIds, $senPerPoint): array {
            $month = self::monthOf($asOf);
            $sent = $this->figures->automationsSent($automationIds, $month);
            $funnels = $this->figures->automationFunnels($automationIds, $month);
            $results = $this->results->forAutomations($automationIds, $month);
            $byAutomation = [];

            foreach ($automationIds as $id) {
                $funnel = $funnels->get($id);
                $result = $results->get($id);

                if ($funnel === null && $result === null && ! $sent->has($id)) {
                    continue;
                }

                $byAutomation[$id] = [
                    'sent' => $sent->get($id, 0),
                    'rate' => $funnel?->responseRate(),
                    'sales' => $result?->sales,
                    'cost' => (int) round($result?->cost($senPerPoint) ?? 0.0),
                    'roi' => $result?->roi($senPerPoint),
                ];
            }

            return ['month' => ['from' => $month[0], 'until' => $month[1]], 'byAutomation' => $byAutomation];
        });
    }

    /**
     * The Automation page's figures (K8c), this month as All Automations counts it: its results over the runs that
     * went out this month; From Message to Order of the Members first messaged this month, whole and by channel, with
     * each channel's sales and messaging cost; why its WhatsApp messages failed; its trend by day from the 1st, each
     * day's figure as it stood that day; and By Trigger Month, each month's Members and results.
     *
     * @return array<string, mixed>
     */
    public function automationPage(int $automationId): array
    {
        $senPerPoint = $this->points->sen();

        return $this->read(function (string $asOf) use ($automationId, $senPerPoint): array {
            $key = OutreachKey::Automation;
            $month = self::monthOf($asOf);
            $funnels = $this->figures->automationFunnelsByMonth($automationId);
            $results = $this->results->forAutomationByMonth($automationId)->mapWithKeys(fn (array $row): array => [$row['month']->format('Y-m') => $row['result']]);
            $names = $funnels->keys()->merge($results->keys())->unique()->sortDesc()->values();
            $months = $names->map(function (string $name) use ($funnels, $results, $senPerPoint): array {
                $funnel = $funnels->get($name);
                $result = $results->get($name);

                return [
                    'month' => $name,
                    'messaged' => $funnel->messaged ?? 0,
                    'ordered' => $funnel->orderedAfter ?? 0,
                    'rate' => $funnel?->responseRate(),
                    'sales' => $result->sales ?? 0,
                    'cost' => (int) round($result?->cost($senPerPoint) ?? 0.0),
                    'roi' => $result?->roi($senPerPoint),
                ];
            })->all();

            return [
                'month' => ['from' => $month[0], 'until' => $month[1]],
                'result' => $this->results->forAutomations([$automationId], $month)->get($automationId)?->toArray($senPerPoint),
                'funnel' => $this->figures->automationFunnels([$automationId], $month)->get($automationId)?->toArray(),
                'sent' => $this->figures->automationsSent([$automationId], $month)->get($automationId, 0),
                'byChannel' => $this->split($key, $automationId, 'channel', $month),
                'failures' => $this->failures($key, $automationId, $month),
                'trend' => self::trend($this->figures->trend($key, $automationId, $month), 0),
                'months' => $months,
            ];
        });
    }

    /**
     * Its funnel, sales and messaging cost split by channel or send, all days or the days given. Cost in whole sen.
     *
     * @param  'channel'|'broadcast_id'  $by
     * @param  array{0: string, 1: string}|null  $days
     * @return array{funnel: array<string|int, array<string, mixed>>, sales: array<string|int, int>, cost: array<string|int, int>}
     */
    private function split(OutreachKey $key, int $id, string $by, ?array $days = null): array
    {
        return [
            'funnel' => $this->figures->funnelSplit($key, $id, $by, $days)->map->toArray()->all(),
            'sales' => $this->figures->salesSplit($key, $id, $by, $days)->all(),
            'cost' => $this->figures->costSplit($key, $id, $by, $days)->map(fn (float $cost): int => (int) round($cost))->all(),
        ];
    }

    /**
     * Its failed messages by channel and reason, all days or the days given.
     *
     * @param  array{0: string, 1: string}|null  $days
     * @return array<string, array<string, int>>
     */
    private function failures(OutreachKey $key, int $id, ?array $days = null): array
    {
        $failures = [];

        foreach ($this->figures->deliveries($key, $id, $days) as $row) {
            if ($row['status'] === 'failed') {
                $reason = $row['reason'] ?? 'unknown';
                $failures[$row['channel']][$reason] = ($failures[$row['channel']][$reason] ?? 0) + $row['deliveries'];
            }
        }

        return $failures;
    }

    /**
     * The last Closed Day's month, from its 1st to that day.
     *
     * @return array{0: string, 1: string}
     */
    private static function monthOf(string $asOf): array
    {
        return [CarbonImmutable::parse($asOf)->startOfMonth()->toDateString(), $asOf];
    }

    /**
     * Each day of the trend with its figures as they stood that day, summed from the first: Attributable Sales,
     * Members Messaged, orders (a self-promote Campaign's Vouchers Used), Response Rate (Members who ordered after ÷
     * messaged) and Overall ROI, on CampaignResult's formula with a cost paid up front (a self-promote Campaign's
     * Promotion Spend, in sen) counted from the first day; null before anyone was messaged, or without any cost.
     * Points are not in it: no Campaign from the builder gives them.
     *
     * @param  list<array{date: CarbonImmutable, messaged: int, ordered: int, orders: int, sales: int, discount: int, cashPaid: int, cost: float}>  $days
     * @return list<array{date: string, sales: int, messaged: int, orders: int, responseRate: float|null, roi: float|null}>
     */
    private static function trend(array $days, int $upfrontCost): array
    {
        $sum = ['messaged' => 0, 'ordered' => 0, 'orders' => 0, 'sales' => 0, 'discount' => 0, 'cashPaid' => 0, 'cost' => 0.0];
        $points = [];

        foreach ($days as $day) {
            foreach (array_keys($sum) as $field) {
                $sum[$field] += $day[$field];
            }

            $cost = $sum['discount'] + $sum['cashPaid'] + $sum['cost'] + $upfrontCost;
            $points[] = [
                'date' => $day['date']->toDateString(),
                'sales' => $sum['sales'],
                'messaged' => $sum['messaged'],
                'orders' => $sum['orders'],
                'responseRate' => $sum['messaged'] === 0 ? null : $sum['ordered'] / $sum['messaged'],
                'roi' => CampaignResult::returnOn($sum['sales'], $cost),
            ];
        }

        return $points;
    }

    /**
     * @param  Closure(string): array<string, mixed>  $read  given the last Closed Day
     * @return array<string, mixed>
     */
    private function read(Closure $read): array
    {
        try {
            $asOf = FactsAsOf::latest();

            return ['asOf' => $asOf?->date->toDateString(), 'unavailable' => false, ...($asOf === null ? [] : $read($asOf->date->toDateString()))];
        } catch (QueryException $exception) {
            report($exception);

            return ['asOf' => null, 'unavailable' => true];
        }
    }
}
