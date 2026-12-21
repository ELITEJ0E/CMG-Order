<?php

namespace App\Campaigns;

use App\Analytics\Period;
use App\Analytics\TrendPoints;
use App\Automations\Automation;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Http\CampaignPage;
use App\Segments\Segment;
use App\Tenancy\TenantNotSet;
use App\Warehouse\CampaignSends;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Campaign Performance (CDP prototype v1.1 `campaign-performance.html`, CPERF in `cards-campaigns.js`, the five figure
 * pages' `campaign-trends.js`; K9): what the Campaigns and Automations that sent in the chosen dates did, against the
 * period before. A period counts the sends that went out in it, by their send day, with everything credited to each so
 * far, and the Members first messaged in it; a self-promote Campaign sends nothing, so it is not in it. Overall ROI is
 * CampaignResult's (HITL 93). Money in sen; points at their cash value now (PointWorth).
 */
final readonly class CampaignPerformance
{
    /** The figures a trend line can draw, each from CampaignTotals. */
    public const FIGURES = ['messaged', 'ordered', 'optOuts', 'rate', 'sales', 'cost', 'roi', 'messagingRoi', 'voucherRoi'];

    /** The channels a Campaign sends on, in Messaging Channels' order. */
    public const CHANNELS = ['whatsapp', 'sms', 'push'];

    public function __construct(private CampaignSends $sends, private PointWorth $points) {}

    /**
     * The page's cards: the figures against the period before (none when it sent nothing) and each one's running total
     * point by point, for the KPI cards' spark lines; each Campaign and Automation with sales or cost, for Cost and Sales
     * and Top 5 Performers; the messaging cost by channel, the Automations' as one, for Cost Breakdown; and Messaging
     * Channels, the Campaign sends by channel.
     *
     * @return array<string, mixed>
     *
     * @throws TenantNotSet
     */
    public function overview(Period $period): array
    {
        $now = $this->read($period->start(), $period->end, channels: true);
        $byChannel = $now->byChannel();

        return [
            ...$this->headlineOf($period, $now),
            'outreach' => array_values(array_filter(array_map(
                fn (string $key, CampaignTotals $totals): ?array => $totals->sales > 0 || $totals->cost() > 0
                    ? [...$this->describe($now->outreach[$key]), 'sales' => $totals->sales, 'cost' => (int) round($totals->cost()), 'roi' => $totals->roi()]
                    : null,
                array_keys($outreach = $now->by(fn (array $part): string => $part['key'])),
                $outreach,
            ))),
            'messaging' => [
                ...array_map(fn (string $channel): int => (int) round($now->channels[$channel]['messaging'] ?? 0.0), array_combine(self::CHANNELS, self::CHANNELS)),
                'automations' => (int) round($byChannel['automations']->messaging),
            ],
            'channels' => self::channelRows($now, $byChannel),
        ];
    }

    /**
     * Messaging Channels' rows alone: the Campaign sends by channel in the period (All Members' Reachable drawer, CDP
     * v1.1 gaps W6).
     *
     * @return list<array<string, mixed>>
     *
     * @throws TenantNotSet
     */
    public function channels(Period $period): array
    {
        $now = $this->read($period->start(), $period->end, channels: true);

        return self::channelRows($now, $now->byChannel());
    }

    /**
     * @param  array<string, CampaignTotals>  $byChannel
     * @return list<array<string, mixed>>
     */
    private static function channelRows(SendsInDates $now, array $byChannel): array
    {
        return array_map(fn (string $channel): array => [
            'channel' => $channel,
            ...($byChannel[$channel] ?? new CampaignTotals)->toArray(),
            'sent' => $now->channels[$channel]['sent'] ?? 0,
        ], self::CHANNELS);
    }

    /**
     * The figures against the period before and each one's running total, without the page's breakdowns: Home's
     * Overall ROI card (v1.1 `home.html`, `campaigns.overall-roi`), the same card as the page's.
     *
     * @return array{now: array<string, mixed>, before: array<string, mixed>|null, spark: array<string, list<int|float|null>>}
     *
     * @throws TenantNotSet
     */
    public function headline(Period $period): array
    {
        return $this->headlineOf($period, $this->read($period->start(), $period->end));
    }

    /**
     * @return array{now: array<string, mixed>, before: array<string, mixed>|null, spark: array<string, list<int|float|null>>}
     *
     * @throws TenantNotSet
     */
    private function headlineOf(Period $period, SendsInDates $now): array
    {
        return [
            'now' => $now->total()->toArray(),
            'before' => $this->before($period)?->total()->toArray(),
            'spark' => self::running($period->trend(), $now->byDay()),
        ];
    }

    /**
     * A figure page's reading: the figures against the period before; every figure point by point, and in the period
     * before; Response Rate's Average of All, the last 364 days' rate; and the breakdown's parts, each in both periods.
     *
     * @return array<string, mixed>
     *
     * @throws TenantNotSet
     */
    public function measure(CampaignMeasure $measure, Period $period, bool $mobileApp): array
    {
        $now = $this->read($period->start(), $period->end, channels: in_array('channel', $measure->parts(), true));
        $before = $this->before($period, channels: in_array('channel', $measure->parts(), true));
        $trend = $period->trend();

        return [
            'now' => $now->total()->toArray(),
            'before' => $before?->total()->toArray(),
            'series' => self::series($trend, $now->byDay()),
            'previous' => $before === null ? null : self::series($trend, $before->byDay(), previous: true),
            'average' => $measure === CampaignMeasure::ResponseRate ? $this->read($period->end->subDays(363), $period->end)->total()->rate() : null,
            'breakdown' => array_combine($measure->parts(), array_map(fn (string $part): array => $this->breakdown($part, $now, $before, $mobileApp), $measure->parts())),
        ];
    }

    /**
     * Compare campaigns' list (`campaign-trends.js` `picks`): the Campaigns that have sent, but a self-promote one, the
     * latest first, with the days they ran; then the Automations that have run.
     *
     * @return list<array{key: string, name: string, automation: bool, from: string|null, until: string|null}>
     */
    public function compareWith(): array
    {
        $sent = [BroadcastStatus::Sending, BroadcastStatus::Sent];
        $campaigns = Campaign::query()
            ->where('timing', '!=', CampaignTiming::SelfPromote)
            ->whereHas('broadcasts', fn (Builder $sends) => $sends->whereIn('status', $sent))
            ->with('broadcasts')
            ->get()
            // The latest sent first, then the newest.
            ->sortBy(fn (Campaign $campaign): array => [-$campaign->broadcasts->whereIn('status', $sent)->max('send_at')->getTimestamp(), -$campaign->id])
            ->map(fn (Campaign $campaign): array => [
                'key' => OutreachFacts::campaignKey($campaign->id),
                'name' => $campaign->name,
                'automation' => false,
                ...(CampaignPage::runs($campaign, $campaign->broadcasts) ?? ['from' => null, 'until' => null]),
            ]);
        $automations = Automation::query()->whereNotNull('first_fired_at')->orderBy('name')->get()
            ->map(fn (Automation $automation): array => ['key' => OutreachFacts::automationKey($automation->id), 'name' => $automation->name, 'automation' => true, 'from' => null, 'until' => null]);

        return [...$campaigns->values()->all(), ...$automations->all()];
    }

    /**
     * The picked Campaigns' and Automations' figures point by point, in the order picked (up to four, by key: `c12`,
     * `a3`); a key that is not the Tenant's is left out. A count or an amount reads zero where it sent nothing; a rate,
     * nothing.
     *
     * @return list<array{key: string, name: string, series: array<string, list<int|float|null>>}>
     *
     * @throws TenantNotSet
     */
    public function compared(Period $period, mixed $compare): array
    {
        $keys = array_slice(array_values(array_unique(array_filter(
            explode(',', is_string($compare) ? $compare : ''),
            fn (string $key): bool => preg_match('/^[ca][1-9][0-9]{0,9}$/', $key) === 1,
        ))), 0, 4);
        $facts = $this->facts(
            array_map(fn (string $key): int => (int) substr($key, 1), array_filter($keys, fn (string $key): bool => $key[0] === 'c')),
            array_map(fn (string $key): int => (int) substr($key, 1), array_filter($keys, fn (string $key): bool => $key[0] === 'a')),
        );
        $now = $keys === [] ? null : $this->read($period->start(), $period->end);

        return array_values(array_map(fn (string $key): array => [
            'key' => $key,
            'name' => $facts[$key]->name,
            'series' => self::series($period->trend(), $now?->only($key)->byDay() ?? []),
        ], array_filter($keys, fn (string $key): bool => isset($facts[$key]))));
    }

    /**
     * A breakdown tab's rows, each part in both periods (none before when there is no period before).
     *
     * @return list<array{key: string, name?: string, href?: string, now: array<string, mixed>, before: array<string, mixed>|null}>
     */
    private function breakdown(string $part, SendsInDates $now, ?SendsInDates $before, bool $mobileApp): array
    {
        if ($part === 'cost') {
            $costs = fn (?SendsInDates $read): ?array => $read === null ? null : self::costTypes($read->total());

            return self::rows($costs($now) ?? [], $costs($before), fn (string $key): bool => $key !== 'discount' || $mobileApp);
        }

        if ($part === 'channel') {
            return self::rows($now->byChannel(), $before?->byChannel());
        }

        $outreach = [...($before === null ? [] : $before->outreach), ...$now->outreach];
        $keyOf = match ($part) {
            'outreach' => fn (array $sent): string => $sent['key'],
            'type' => fn (array $sent): string => $outreach[$sent['key']]->type,
            'goal' => fn (array $sent): string => $outreach[$sent['key']]->goal,
            'segment' => $this->segmentOf([...$now->parts, ...($before === null ? [] : $before->parts)], $outreach),
        };
        $rows = self::rows($now->by($keyOf), $before?->by($keyOf));

        if ($part === 'outreach') {
            return array_map(fn (array $row): array => [...$row, 'name' => $outreach[$row['key']]->name, 'href' => $outreach[$row['key']]->href()], $rows);
        }

        if ($part === 'segment') {
            $names = Segment::query()->whereKey(array_map(fn (array $row): int => (int) substr($row['key'], 1), array_filter($rows, fn (array $row): bool => $row['key'][0] === 's')))->get()
                ->mapWithKeys(fn (Segment $segment): array => ["s{$segment->id}" => $segment->displayName()])->all();

            return array_map(fn (array $row): array => isset($names[$row['key']]) ? [...$row, 'name' => $names[$row['key']]] : $row, $rows);
        }

        if ($part === 'type') {
            usort($rows, fn (array $a, array $b): int => array_search($a['key'], ['once', 'repeating', 'automation'], true) <=> array_search($b['key'], ['once', 'repeating', 'automation'], true));
        }

        return $rows;
    }

    /**
     * Each part's Segment: a Campaign's send's (`s12`, `none` for a send to no Segment), an Automation's trigger
     * (`t:lapsed`), as the prototype names an Automation's audience.
     *
     * @param  list<array{day: string, key: string, broadcastId: int|null, channel: string|null, totals: CampaignTotals}>  $parts
     * @param  array<string, OutreachFacts>  $outreach
     * @return \Closure(array{day: string, key: string, broadcastId: int|null, channel: string|null, totals: CampaignTotals}): string
     */
    private function segmentOf(array $parts, array $outreach): \Closure
    {
        $segments = Broadcast::query()->whereKey(array_values(array_unique(array_filter(array_column($parts, 'broadcastId')))))->pluck('segment_id', 'id')->all();

        return function (array $sent) use ($outreach, $segments): string {
            $facts = $outreach[$sent['key']];

            if ($facts->isAutomation()) {
                return "t:{$facts->trigger}";
            }

            $segment = $sent['broadcastId'] === null ? null : ($segments[$sent['broadcastId']] ?? null);

            return $segment === null ? 'none' : "s{$segment}";
        };
    }

    /**
     * Rows for both periods' sums, every key in either; `keep` leaves some out.
     *
     * @param  array<string, CampaignTotals>  $now
     * @param  array<string, CampaignTotals>|null  $before
     * @param  (\Closure(string): bool)|null  $keep
     * @return list<array{key: string, now: array<string, mixed>, before: array<string, mixed>|null}>
     */
    private static function rows(array $now, ?array $before, ?\Closure $keep = null): array
    {
        $keys = array_values(array_unique([...array_map('strval', array_keys($now)), ...array_map('strval', array_keys($before ?? []))]));

        return array_values(array_map(fn (string $key): array => [
            'key' => $key,
            'now' => ($now[$key] ?? new CampaignTotals)->toArray(),
            'before' => $before === null ? null : ($before[$key] ?? new CampaignTotals)->toArray(),
        ], array_filter($keys, fn (string $key): bool => $keep === null || $keep($key))));
    }

    /**
     * Total Cost by its kinds (`rowsCost`): messaging, the Voucher discount and points.
     *
     * @return array<string, CampaignTotals>
     */
    private static function costTypes(CampaignTotals $total): array
    {
        return [
            'messaging' => new CampaignTotals(messaging: $total->messaging),
            'discount' => new CampaignTotals(discount: $total->discount),
            'points' => new CampaignTotals(points: $total->points),
        ];
    }

    /**
     * Each figure point by point: each point's own sends.
     *
     * @param  array<string, CampaignTotals>  $byDay
     * @return array<string, list<int|float|null>>
     */
    private static function series(TrendPoints $trend, array $byDay, bool $previous = false): array
    {
        // A compare point the range has none for is null.
        $points = array_map(fn (?CampaignTotals $totals): ?array => $totals?->toArray(), $trend->fold($byDay, new CampaignTotals, fn (CampaignTotals $sum, CampaignTotals $day): CampaignTotals => $sum->plus($day), $previous));

        return array_combine(self::FIGURES, array_map(fn (string $figure): array => array_map(fn (?array $point): int|float|null => $point === null ? null : $point[$figure], $points), self::FIGURES));
    }

    /**
     * Each figure as it stood at the end of each point, from the period's first day (`campaign-kpis.js`: a running total
     * to date); nothing before the first point with anything.
     *
     * @param  array<string, CampaignTotals>  $byDay
     * @return array<string, list<int|float|null>>
     */
    private static function running(TrendPoints $trend, array $byDay): array
    {
        $sum = new CampaignTotals;
        $points = array_map(function (CampaignTotals $point) use (&$sum): ?array {
            $sum = $sum->plus($point);

            return $sum->isEmpty() ? null : $sum->toArray();
        }, $trend->fold($byDay, new CampaignTotals, fn (CampaignTotals $total, CampaignTotals $day): CampaignTotals => $total->plus($day)));

        return array_combine(self::FIGURES, array_map(fn (string $figure): array => array_map(fn (?array $point): int|float|null => $point[$figure] ?? null, $points), self::FIGURES));
    }

    /**
     * The period before, as long; none when the first order cuts it, or when nothing went out in it (CPERF: no
     * comparison figure, no comparison).
     *
     * @throws TenantNotSet
     */
    private function before(Period $period, bool $channels = false): ?SendsInDates
    {
        $previous = $period->previous();
        $read = $previous === null ? null : $this->read($previous[0], $previous[1], $channels);

        return $read === null || $read->total()->isEmpty() ? null : $read;
    }

    /**
     * @throws TenantNotSet
     */
    private function read(CarbonImmutable $from, CarbonImmutable $to, bool $channels = false): SendsInDates
    {
        [$from, $to] = [$from->toDateString(), $to->toDateString()];
        $results = $this->sends->results($from, $to);
        $members = $this->sends->members($from, $to);
        $rows = [...$results, ...$members];
        $outreach = $this->facts(
            array_values(array_unique(array_filter(array_column($rows, 'campaignId')))),
            array_values(array_unique(array_filter(array_column($rows, 'automationId')))),
        );
        $sen = $this->points->sen();
        $key = fn (array $row): string => $row['campaignId'] === null ? OutreachFacts::automationKey((int) $row['automationId']) : OutreachFacts::campaignKey($row['campaignId']);
        $parts = [];

        foreach ($results as $row) {
            $parts[] = [
                'day' => $row['day'], 'key' => $key($row), 'broadcastId' => $row['broadcastId'], 'channel' => null,
                'totals' => new CampaignTotals(sends: $row['sends'], sales: $row['sales'], discount: $row['discount'], messaging: $row['messaging'], points: $row['pointsGiven'] * $sen),
            ];
        }

        foreach ($members as $row) {
            $asks = $outreach[$key($row)]->asks ?? false;
            $parts[] = [
                'day' => $row['day'], 'key' => $key($row), 'broadcastId' => $row['broadcastId'], 'channel' => $row['channel'],
                'totals' => new CampaignTotals(messaged: $row['messaged'], asked: $asks ? 0 : $row['messaged'], ordered: $asks ? 0 : $row['ordered'], optOuts: $row['optedOut']),
            ];
        }

        // A row whose Campaign or Automation is gone from the app is left out, as nothing could name it.
        $parts = array_values(array_filter($parts, fn (array $part): bool => isset($outreach[$part['key']])));

        return new SendsInDates($parts, $channels ? $this->sends->campaignChannels($from, $to) : [], $outreach);
    }

    /**
     * @param  list<int>  $campaignIds
     * @param  list<int>  $automationIds
     * @return array<string, OutreachFacts>
     */
    private function facts(array $campaignIds, array $automationIds): array
    {
        $facts = [];

        foreach ($campaignIds === [] ? [] : Campaign::query()->whereKey($campaignIds)->get() as $campaign) {
            $facts[OutreachFacts::campaignKey($campaign->id)] = OutreachFacts::ofCampaign($campaign);
        }

        foreach ($automationIds === [] ? [] : Automation::query()->whereKey($automationIds)->get() as $automation) {
            $facts[OutreachFacts::automationKey($automation->id)] = OutreachFacts::ofAutomation($automation);
        }

        return $facts;
    }

    /**
     * @return array{key: string, name: string, automation: bool, href: string}
     */
    private function describe(OutreachFacts $facts): array
    {
        return ['key' => $facts->key, 'name' => $facts->name, 'automation' => $facts->isAutomation(), 'href' => $facts->href()];
    }
}
