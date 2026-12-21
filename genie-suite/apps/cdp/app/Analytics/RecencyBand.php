<?php

namespace App\Analytics;

use App\Customer\Loyalty\LoyaltyChannel;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\LoyaltyHistory;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * One Recency band's drawer (CDP v1.1 gaps W20; prototype v1.1 `recency-band.js`), opened from a band row on Member
 * Trends and on Recency: the band's Members on the period's last day, totals only, never a Member.
 *
 * Its Members are the row's own (`Lifecycle::stages`), and so is its share, Share of Base: of the four visited stages
 * together on the last day, Never visited left out (HITL 15; v1.1 `TOT`), as both pages' band rows show it, so the row
 * and its drawer agree. Its line is the row's too, beside All Members, the four visited stages together. Days quiet are the last day less each band Member's last
 * Visit on or before it (the stage span covering the day, `cdp_member_stage_spans`): the median, and the 10th and 90th
 * percentiles that bound the middle 80%.
 *
 * Where they came from and where they went compare the last day with the day before the dates (v1.1 `d0`), not the
 * compare range: Came From is each band Member's stage then (null, "No order yet", when they had not visited or not
 * joined), Went is where the band's Members on that day are on the last day. No Member leaves a band (anonymised Members
 * keep their stage, ADR-043), so v1.1's "Left" has no row. Both are null when the dates start on the Tenant's first
 * order, as there is no day before.
 *
 * Their tier is the one they were on that last day (`cdp_member_tier_spans`, W20a2; Q2), a Member with none yet on the
 * programme's lowest, as the CDP shows them (8a2): most Members first, as v1.1's `mixFor`, ties in the programme's order
 * (lowest first) and any tier it no longer has after. With
 * the programme off, or no tiers, there are none to show (null). The usual Order Channel is the profile's, as of the
 * latest build (Q2); the Mobile App's only with the Mobile App.
 */
final readonly class RecencyBand
{
    public function __construct(
        private LifecycleHistory $history,
        private MemberFacts $facts,
        private Lifecycle $lifecycle,
        private LoyaltyHistory $loyalty,
        private ProgrammeTerms $programme,
    ) {}

    /**
     * @param  Stage  $stage  one of the visited stages
     * @param  bool  $app  whether the Tenant has the Mobile App
     * @return array{dayBefore: string|null, members: int, share: float|null, days: array{median: int, low: int, high: int}|null, trend: array{band: list<int>, all: list<int>}, cameFrom: list<array{stage: string|null, members: int}>|null, wentTo: list<array{stage: string, members: int}>|null, tiers: list<array{key: string, members: int}>|null, channels: list<array{key: string|null, members: int}>}
     *
     * @throws TenantNotSet
     */
    public function read(Period $period, Stage $stage, bool $app): array
    {
        $stages = collect($this->lifecycle->stages($period)['stages'])->keyBy('key');
        $band = $stages->get($stage->value);
        $visited = array_map(fn (Stage $visited): array => $stages->get($visited->value)['trend'], Stage::visited());
        $bands = array_sum(array_map(fn (Stage $visited): int => $stages->get($visited->value)['members'], Stage::visited()));
        $before = $period->start()->subDay();
        $before = $before->lt($period->firstOrderOn) ? null : $before;

        return [
            'dayBefore' => $before?->toDateString(),
            'members' => $band['members'],
            'share' => $bands === 0 ? null : $band['members'] / $bands,
            'days' => $this->daysQuiet($period->end, $stage),
            'trend' => [
                'band' => $band['trend'],
                'all' => array_map(fn (int ...$members): int => array_sum($members), ...$visited),
            ],
            'cameFrom' => $before === null ? null : $this->cameFrom($before, $period->end, $stage),
            'wentTo' => $before === null ? null : $this->wentTo($before, $period->end, $stage),
            'tiers' => $this->tiers($period->end, $stage),
            'channels' => $this->channels($period->end, $stage, $app),
        ];
    }

    /**
     * The band's Members' days quiet on the day: the median, and the 10th and 90th percentiles; null with no Members.
     *
     * @return array{median: int, low: int, high: int}|null
     *
     * @throws TenantNotSet
     */
    private function daysQuiet(CarbonImmutable $day, Stage $stage): ?array
    {
        $quiet = $this->spansOn($day)
            ->where('stage', $stage->value)
            ->selectRaw('?::date - visited_on as quiet', [$day->toDateString()]);
        $row = $this->history->spans()->newQuery()
            ->fromSub($quiet, 'band')
            ->selectRaw('percentile_disc(0.5) within group (order by quiet) as median')
            ->selectRaw('percentile_disc(0.1) within group (order by quiet) as low')
            ->selectRaw('percentile_disc(0.9) within group (order by quiet) as high')
            ->first();

        return $row === null || $row->median === null
            ? null
            : ['median' => (int) $row->median, 'low' => (int) $row->low, 'high' => (int) $row->high];
    }

    /**
     * The band's Members on the last day by their stage on the day before; null for who had not visited or joined.
     *
     * @return list<array{stage: string|null, members: int}>
     *
     * @throws TenantNotSet
     */
    private function cameFrom(CarbonImmutable $before, CarbonImmutable $last, Stage $stage): array
    {
        $rows = $this->history->spans()->newQuery()
            ->fromSub($this->spansOn($last)->where('stage', $stage->value)->select('member_id'), 'now')
            ->leftJoinSub($this->spansOn($before)->select('member_id', 'stage'), 'was', 'was.member_id', '=', 'now.member_id')
            ->groupBy('was.stage')
            ->selectRaw('was.stage as stage, count(*) as members')
            ->get()
            // Never visited is "No order yet", as is not having joined.
            ->groupBy(fn (object $row): string => $row->stage === Stage::NeverVisited->value ? '' : (string) $row->stage)
            ->map(fn (Collection $rows, string $was): array => ['stage' => $was === '' ? null : $was, 'members' => (int) $rows->sum('members')]);

        return self::ranked($rows, 'stage', array_map(fn (Stage $visited): string => $visited->value, Stage::visited()));
    }

    /**
     * The band's Members on the day before by their stage on the last day.
     *
     * @return list<array{stage: string, members: int}>
     *
     * @throws TenantNotSet
     */
    private function wentTo(CarbonImmutable $before, CarbonImmutable $last, Stage $stage): array
    {
        $rows = $this->history->spans()->newQuery()
            ->fromSub($this->spansOn($before)->where('stage', $stage->value)->select('member_id'), 'was')
            ->joinSub($this->spansOn($last)->select('member_id', 'stage'), 'now', 'now.member_id', '=', 'was.member_id')
            ->groupBy('now.stage')
            ->selectRaw('now.stage as stage, count(*) as members')
            ->get()
            ->map(fn (object $row): array => ['stage' => $row->stage, 'members' => (int) $row->members]);

        return self::ranked($rows, 'stage', array_map(fn (Stage $visited): string => $visited->value, Stage::visited()));
    }

    /**
     * The band's Members on the day by their tier on it, the programme's lowest for those with none yet; null with the
     * programme off or no tiers. Tiers with Members only, most first.
     *
     * @return list<array{key: string, members: int}>|null
     *
     * @throws TenantNotSet
     */
    private function tiers(CarbonImmutable $day, Stage $stage): ?array
    {
        $terms = $this->programme->current();
        $codes = array_column($terms['tiers'], 'code');

        if (! $terms['enabled'] || $codes === []) {
            return null;
        }

        $date = $day->toDateString();
        $onTier = $this->loyalty->tierSpans()
            ->where('started_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('ended_on')->orWhere('ended_on', '>=', $date))
            ->select('member_id', 'tier');
        $rows = $this->history->spans()->newQuery()
            ->fromSub($this->spansOn($day)->where('stage', $stage->value)->select('member_id'), 'band')
            ->leftJoinSub($onTier, 'tiers', 'tiers.member_id', '=', 'band.member_id')
            ->groupBy('tiers.tier')
            ->selectRaw('tiers.tier as tier, count(*) as members')
            ->get()
            ->groupBy(fn (object $row): string => $row->tier ?? $codes[0])
            ->map(fn (Collection $rows): int => (int) $rows->sum('members'));

        return self::ranked($rows->filter(fn (int $members): bool => $members > 0)->map(fn (int $members, string $code): array => ['key' => $code, 'members' => $members]), 'key', $codes);
    }

    /**
     * The band's Members on the day by their usual Order Channel (null: no Visit in the year to the latest build).
     *
     * @return list<array{key: string|null, members: int}>
     *
     * @throws TenantNotSet
     */
    private function channels(CarbonImmutable $day, Stage $stage, bool $app): array
    {
        $profile = MemberFacts::PROFILE;
        $rows = $this->facts->profiles()
            ->joinSub($this->spansOn($day)->where('stage', $stage->value)->select('member_id'), 'band', 'band.member_id', '=', "{$profile}.member_id")
            ->groupBy("{$profile}.main_channel")
            ->selectRaw("{$profile}.main_channel as key, count(*) as members")
            ->get()
            ->map(fn (object $row): array => ['key' => $row->key, 'members' => (int) $row->members])
            ->reject(fn (array $row): bool => ! $app && $row['key'] !== null && (LoyaltyChannel::tryFrom($row['key'])?->needsMobileApp() ?? false));

        return self::ranked($rows, 'key', array_map(fn (LoyaltyChannel $channel): string => $channel->value, LoyaltyChannel::EARNING));
    }

    /**
     * Each Member's stage span covering the day.
     *
     * @throws TenantNotSet
     */
    private function spansOn(CarbonImmutable $day): Builder
    {
        $date = $day->toDateString();

        return $this->history->spans()
            ->where('started_on', '<=', $date)
            ->where(fn (Builder $query) => $query->whereNull('ended_on')->orWhere('ended_on', '>=', $date));
    }

    /**
     * Most Members first; as many in the order given, then any other key A to Z, then none (null) last.
     *
     * @template T of array{members: int}
     *
     * @param  Collection<array-key, T>  $rows
     * @param  list<string>  $order
     * @return list<T>
     */
    private static function ranked(Collection $rows, string $key, array $order): array
    {
        $place = fn (array $row): array => [
            -$row['members'],
            $row[$key] === null ? 2 : (in_array($row[$key], $order, true) ? 0 : 1),
            $row[$key] === null ? 0 : (array_search($row[$key], $order, true) ?: 0),
            (string) $row[$key],
        ];

        return $rows->sort(fn (array $a, array $b): int => $place($a) <=> $place($b))->values()->all();
    }
}
