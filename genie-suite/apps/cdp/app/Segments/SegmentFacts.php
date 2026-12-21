<?php

namespace App\Segments;

use App\Analytics\Rhythm;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Tenancy\TenantNotSet;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;

/**
 * Runs a Segment's rules against the warehouse (D1), for the current Tenant, as one query through MemberFacts.
 *
 * Facts with one value per Member are conditions on the profile mart. Each distinct window the rules use is one
 * aggregate over a daily mart, from `as_of - N + 1` to `as_of`, joined on the Member (D6); a window no rule uses is
 * never computed. Every window and every "in the last N days" counts back from the as-of date, not from today.
 */
final class SegmentFacts
{
    private const PROFILE = MemberFacts::PROFILE;

    /** Compare's figures cover the 91 days to the as-of date (slice 12, D13). */
    public const SUMMARY_DAYS = 91;

    /** The days the builder's Matching Members counts Visits over (CDP hi-fi v1.0 `builder.html`'s Visits (90d), HITL 23). */
    public const RECENT_VISIT_DAYS = 90;

    public function __construct(
        private readonly MemberFacts $facts,
        private readonly ProgrammeTiers $tiers,
    ) {}

    /**
     * Given `$among` (an Automation's Members of a month, K8b), only those Members.
     *
     * @param  list<string>|null  $among
     *
     * @throws TenantNotSet
     */
    public function count(Rules $rules, CarbonImmutable $asOf, ?array $among = null): int
    {
        return $this->only($this->matching($rules, $asOf), $among)->count();
    }

    /**
     * How many Members match, and how many of them each channel reaches (D10): their consent, and for push, an active
     * phone too (slice 9c, D17). `smsInstead` is how many push cannot reach that consent to SMS: whom a push with
     * SMS fallback texts. `averageSpend` is what they have paid over all time, on average, in sen (the builder's
     * Average Lifetime Spend, v1.1 `builder.html`); null when no one matches.
     *
     * @return array{members: int, reachable: array<string, int>, smsInstead: int, anyChannel: int, averageSpend: float|null}
     *
     * @throws TenantNotSet
     */
    public function tally(Rules $rules, CarbonImmutable $asOf): array
    {
        $reaches = collect(Fact::CHANNELS)->mapWithKeys(fn (string $channel): array => [$channel => $this->reaches($channel)]);
        $counts = $reaches->map(fn (string $condition, string $channel): string => "count(*) filter (where {$condition}) as {$channel}")->implode(', ');
        $smsInstead = sprintf('count(*) filter (where not (%s) and %s) as sms_instead', $reaches['push'], $reaches['sms']);
        $row = $this->matching($rules, $asOf)->selectRaw("count(*) as members, {$counts}, {$smsInstead}, count(*) filter (where {$this->reachesAny()}) as any_channel, avg(coalesce({$this->column('collected_total')}, 0)) as average_spend")->first();

        return [
            'members' => (int) $row->members,
            'reachable' => $reaches->keys()->mapWithKeys(fn (string $channel): array => [$channel => (int) $row->{$channel}])->all(),
            'smsInstead' => (int) $row->sms_instead,
            'anyChannel' => (int) $row->any_channel,
            'averageSpend' => $row->average_spend === null ? null : (float) $row->average_spend,
        ];
    }

    /**
     * How the matching Members split over a send's channels, tried in order (ADR-046): each counted on the first that
     * reaches them; those none reaches, by whether they consent to marketing on any channel at all; and how many SMS
     * reaches first who have no active push device, who get the SMS Without the App (K2c); and whom each channel could
     * reach on its own, chosen or not. The builder's Reach and Cost (K5). `$leaveOut` are left out before anything is
     * counted.
     *
     * @param  list<string>  $channels  Fact::CHANNELS' names, in the order tried
     * @param  list<string>  $leaveOut  Member IDs
     * @return array{members: int, by: array<string, int>, noConsent: int, noChannel: int, smsNoApp: int, reachable: array<string, int>}
     *
     * @throws TenantNotSet
     */
    public function split(Rules $rules, CarbonImmutable $asOf, array $channels, array $leaveOut = [], ?array $among = null): array
    {
        $reaches = fn (string $channel): string => "coalesce(({$this->reaches($channel)}), false)";
        $before = [];
        $counts = [];

        foreach ($channels as $index => $channel) {
            $condition = implode(' and ', [...array_map(fn (string $earlier): string => "not {$reaches($earlier)}", $before), $reaches($channel)]);
            $counts[] = "count(*) filter (where {$condition}) as c{$index}";

            if ($channel === 'sms') {
                $counts[] = "count(*) filter (where {$condition} and not coalesce({$this->column('push_device')}, false)) as sms_no_app";
            }

            $before[] = $channel;
        }

        // Each channel on its own, chosen or not: who it could reach (the Message step's channel cards).
        foreach (Fact::CHANNELS as $channel) {
            $counts[] = "count(*) filter (where {$reaches($channel)}) as alone_{$channel}";
        }

        $reached = $channels === [] ? 'false' : implode(' or ', array_map($reaches, $channels));
        $consents = implode(' or ', array_map(fn (string $channel): string => "coalesce({$this->column("consent_{$channel}")}, false)", Fact::CHANNELS));
        $counts[] = "count(*) filter (where not ({$reached}) and not ({$consents})) as no_consent";
        $counts[] = "count(*) filter (where not ({$reached}) and ({$consents})) as no_channel";

        $query = $this->only($this->matching($rules, $asOf), $among);

        if ($leaveOut !== []) {
            $query->whereRaw('not ('.self::PROFILE.'.member_id::text = any(?::text[]))', [self::idArray($leaveOut)]);
        }

        $row = $query->selectRaw('count(*) as members, '.implode(', ', $counts))->first();

        return [
            'members' => (int) $row->members,
            'by' => array_combine($channels, array_map(fn (int $index): int => (int) $row->{"c{$index}"}, array_keys($channels))),
            'noConsent' => (int) $row->no_consent,
            'noChannel' => (int) $row->no_channel,
            'smsNoApp' => (int) ($row->sms_no_app ?? 0),
            'reachable' => array_combine(Fact::CHANNELS, array_map(fn (string $channel): int => (int) $row->{"alone_{$channel}"}, Fact::CHANNELS)),
        ];
    }

    /**
     * The query kept to these Members, or as it is for null.
     *
     * @param  list<string>|null  $among
     */
    private function only(Builder $query, ?array $among): Builder
    {
        return $among === null ? $query : $query->whereRaw(self::PROFILE.'.member_id::text = any(?::text[])', [self::idArray($among)]);
    }

    /**
     * Member IDs as one Postgres text array, so thousands of them are one binding.
     *
     * @param  list<string>  $ids
     */
    private static function idArray(array $ids): string
    {
        return '{'.implode(',', array_map(fn (string $id): string => '"'.addcslashes($id, '"\\').'"', $ids)).'}';
    }

    /**
     * The condition for a channel to reach a Member: their consent, and for push, an active phone (slice 9c, D20).
     */
    private function reaches(string $channel): string
    {
        $consent = $this->column("consent_{$channel}");

        return $channel === 'push' ? "{$consent} and {$this->column('push_device')}" : $consent;
    }

    /**
     * The condition for at least one channel to reach a Member.
     */
    private function reachesAny(): string
    {
        return collect(Fact::CHANNELS)->map(fn (string $channel): string => "({$this->reaches($channel)})")->implode(' or ');
    }

    /**
     * Some matching Members, the most recent Visit first, then those who never visited, with what the lists show of
     * each: their Lifecycle Stage, Visits and spend over all time, Visits over the 90 days to the as-of date (the
     * builder's), and whether any channel reaches them. Given `$among` (the builder's search), only those Members.
     *
     * @param  list<string>|null  $among
     * @return list<array{memberId: string, lastVisitOn: string|null, stage: string|null, visits: int, recentVisits: int, spend: int, reachable: bool}>
     *
     * @throws TenantNotSet
     */
    public function sample(Rules $rules, CarbonImmutable $asOf, int $size, ?array $among = null): array
    {
        $rows = $this->matching($rules, $asOf)
            ->when($among !== null, fn (Builder $query) => $query->whereIn(self::PROFILE.'.member_id', $among))
            ->select([
                self::PROFILE.'.member_id',
                self::PROFILE.'.last_visit_on',
                self::PROFILE.'.lifecycle_stage',
                self::PROFILE.'.visits_total',
                self::PROFILE.'.collected_total',
            ])
            ->selectRaw("({$this->reachesAny()}) as reachable")
            ->orderByRaw($this->column('last_visit_on').' desc nulls last')
            ->orderBy(self::PROFILE.'.member_id')
            ->limit($size)
            ->get();

        // Only the sampled Members' days, so the count never sums the whole Tenant's window.
        $recent = $rows->isEmpty() ? collect() : $this->facts->daily()
            ->whereIn('member_id', $rows->pluck('member_id')->all())
            ->whereBetween('business_date', [$this->windowStart($asOf, self::RECENT_VISIT_DAYS), $asOf->toDateString()])
            ->groupBy('member_id')
            ->selectRaw('member_id, sum(visits) as visits')
            ->pluck('visits', 'member_id');

        return $rows
            ->map(fn (object $row): array => [
                'memberId' => $row->member_id,
                'lastVisitOn' => $row->last_visit_on,
                'stage' => $row->lifecycle_stage,
                'visits' => (int) $row->visits_total,
                'recentVisits' => (int) ($recent[$row->member_id] ?? 0),
                'spend' => (int) $row->collected_total,
                'reachable' => (bool) $row->reachable,
            ])
            ->all();
    }

    /**
     * Who matches, by tier or by the channel they order through most (CDP hi-fi v1.0 `segment.html`'s Breakdown):
     * each group's Members, and their Visits and what they paid over the 91 days to the as-of date, so a group's
     * Average Order is measured as the Segment's own. A Member without a tier is on the lowest, as the tier
     * condition counts them; one who has not ordered has no channel (null).
     *
     * @param  'tier'|'main_channel'  $by
     * @return list<array{key: string|null, members: int, visits: int, collected: int}>
     *
     * @throws TenantNotSet
     */
    public function breakdown(Rules $rules, CarbonImmutable $asOf, string $by): array
    {
        $spent = $this->facts->daily()
            ->whereBetween('business_date', [$this->windowStart($asOf, self::SUMMARY_DAYS), $asOf->toDateString()])
            ->groupBy('member_id')
            ->select('member_id')
            ->selectRaw('sum(visits) as visits, sum(collected) as collected');
        $lowest = $by === 'tier' ? ($this->tiers->current()[0]['code'] ?? null) : null;

        return $this->matching($rules, $asOf)
            ->leftJoinSub($spent, 'breakdown_spent', 'breakdown_spent.member_id', '=', self::PROFILE.'.member_id')
            ->selectRaw("{$this->column($by)} as key, count(*) as members, coalesce(sum(breakdown_spent.visits), 0) as visits, coalesce(sum(breakdown_spent.collected), 0) as collected")
            ->groupByRaw($this->column($by))
            // Parts with as many Members keep one order: A to Z, the one with none last.
            ->orderByRaw($this->column($by).' nulls last')
            ->get()
            ->groupBy(fn (object $row): string => (string) ($row->key ?? $lowest))
            ->map(fn ($rows, string $key): array => [
                'key' => $key === '' ? null : $key,
                'members' => (int) $rows->sum('members'),
                'visits' => (int) $rows->sum('visits'),
                'collected' => (int) $rows->sum('collected'),
            ])
            ->sortByDesc('members')
            ->values()
            ->all();
    }

    /**
     * Why each of these Members is not matched: the index of the first rule line they fail, or null for a Member the
     * facts do not have yet (joined since the last build). Members the rules match are left out.
     *
     * @param  list<string>  $ids
     * @return array<string, int|null>
     *
     * @throws TenantNotSet
     */
    public function misses(Rules $rules, CarbonImmutable $asOf, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $known = $this->facts->profiles()->whereIn('member_id', $ids)->pluck('member_id')->all();
        $matched = $this->matching($rules, $asOf)->whereIn(self::PROFILE.'.member_id', $known)->pluck(self::PROFILE.'.member_id')->all();
        $misses = array_fill_keys(array_values(array_diff($ids, $known)), null);
        $left = array_values(array_diff($known, $matched));

        foreach ($rules->toArray()['all'] as $index => $line) {
            if ($left === []) {
                break;
            }

            $passed = $this->matching(Rules::parse(['all' => [$line]]), $asOf)->whereIn(self::PROFILE.'.member_id', $left)->pluck(self::PROFILE.'.member_id')->all();

            foreach (array_diff($left, $passed) as $id) {
                $misses[$id] = $index;
            }

            $left = array_values(array_intersect($left, $passed));
        }

        return $misses;
    }

    /**
     * These Members' own value of a condition's fact, as the condition reads it (CDP prototype v1.1 `builder.html`
     * `theirs`): a date, a count, an amount in sen, a share in percent, days, a code, a list of outlets, or a yes/no.
     * Null when the facts hold none (no Visit in the window for an Average Order, a usual gap not yet known).
     *
     * @param  list<string>  $ids
     * @return array<string, bool|float|int|list<string>|string|null>
     *
     * @throws TenantNotSet
     */
    public function values(Condition $condition, CarbonImmutable $asOf, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->facts->profiles()->whereIn(self::PROFILE.'.member_id', $ids);
        $alias = $this->windowAlias($condition);

        if ($alias !== null) {
            $query->leftJoinSub($this->window($condition, $asOf), $alias, "{$alias}.member_id", '=', self::PROFILE.'.member_id');
        }

        [$sql, $bindings, $cast] = $this->valueOf($condition, $asOf, $alias);

        return $query->selectRaw(self::PROFILE.".member_id as member_id, {$sql} as value", $bindings)->get()
            ->mapWithKeys(fn (object $row): array => [$row->member_id => $row->value === null ? null : $cast($row->value)])
            ->all();
    }

    /**
     * Which of these Members' accounts are anonymised: in no Segment (HITL 10b, ADR-043).
     *
     * @param  list<string>  $ids
     * @return list<string>
     *
     * @throws TenantNotSet
     */
    public function anonymised(array $ids): array
    {
        return $ids === [] ? [] : $this->facts->profiles()->whereIn('member_id', $ids)->where('anonymised', true)->pluck('member_id')->all();
    }

    /**
     * What `values()` selects for a fact, and how it reads the result.
     *
     * @return array{string, list<mixed>, Closure(mixed): (bool|float|int|list<string>|string)}
     */
    private function valueOf(Condition $condition, CarbonImmutable $asOf, ?string $window): array
    {
        $text = fn (mixed $value): string => (string) $value;
        $whole = fn (mixed $value): int => (int) $value;
        $decimal = fn (mixed $value): float => (float) $value;
        $yes = fn (mixed $value): bool => (bool) $value;

        return match ($condition->fact) {
            Fact::LastVisit => [$this->column('last_visit_on'), [], $text],
            Fact::FirstVisit => [$this->column('first_visit_on'), [], $text],
            Fact::Joined => [$this->column('joined_on'), [], $text],
            Fact::TierReached => [$this->column('tier_reached_on'), [], $text],

            Fact::Visits => [$window === null ? $this->column('visits_total') : "coalesce(\"{$window}\".visits, 0)", [], $whole],
            Fact::Spend => [$window === null ? $this->column('collected_total') : "coalesce(\"{$window}\".collected, 0)", [], $whole],
            Fact::AverageSpend => ["\"{$window}\".collected::numeric / nullif(\"{$window}\".visits, 0)", [], $decimal],
            Fact::PointsBalance => [$this->column('points_balance'), [], $whole],
            Fact::PointsEarned => ["coalesce(\"{$window}\".earned, 0)", [], $whole],
            Fact::PointsRedeemed => ["coalesce(\"{$window}\".redeemed, 0)", [], $whole],
            Fact::PointsExpiring => ["coalesce(\"{$window}\".points, 0)", [], $whole],
            Fact::TopOutletShare => [$this->column('top_outlet_share').' * 100', [], $decimal],
            Fact::UsualGapDays => [$this->column('usual_gap_days'), [], $decimal],

            Fact::VisitCadence => [Rhythm::sql($this->column('usual_gap_days')), [], $text],
            Fact::LifecycleStage => [$this->column('lifecycle_stage'), [], $text],
            Fact::FavouriteOutlet => [$this->column('favourite_outlet_id'), [], $text],
            Fact::MainChannel => [$this->column('main_channel'), [], $text],
            Fact::MainOrderType => [$this->column('main_order_type'), [], $text],
            Fact::MainDayPart => [$this->column('main_day_part'), [], $text],
            Fact::JoinedOutlet => [$this->column('joined_outlet_id'), [], $text],
            // A Member with no tier recorded is at the lowest, as `tier()` reads them.
            Fact::Tier => $this->tiers->current() === []
                ? [$this->column('tier'), [], $text]
                : ['coalesce('.$this->column('tier').', ?)', [$this->tiers->current()[0]['code']], $text],
            Fact::VisitedOutlet => $this->visitedOutlets($condition, $asOf),

            Fact::BirthdayMonth => [$this->column('birth_month'), [], $whole],
            Fact::Consent => [$this->column("consent_{$condition->value}"), [], $yes],
            Fact::ProfileComplete => [$this->column('profile_complete'), [], $yes],
        };
    }

    /**
     * The outlets a Member visited in a Visited Outlet condition's window, as `values()` reads them.
     *
     * @return array{string, list<mixed>, Closure(mixed): list<string>}
     */
    private function visitedOutlets(Condition $condition, CarbonImmutable $asOf): array
    {
        $outlets = $this->facts->daily()
            ->selectRaw("coalesce(json_agg(distinct outlet_id order by outlet_id), '[]')")
            ->whereColumn(MemberFacts::DAILY.'.member_id', self::PROFILE.'.member_id')
            ->whereBetween('business_date', [$this->windowStart($asOf, (int) $condition->days), $asOf->toDateString()])
            ->where('visits', '>', 0);

        return ['('.$outlets->toSql().')', $outlets->getBindings(), fn (mixed $value): array => array_values(array_map('strval', (array) json_decode((string) $value, true)))];
    }

    /**
     * Every matching Member's ID: for membership history (8c) and a Campaign's Audience Snapshot (slice 10).
     *
     * @return list<string>
     *
     * @throws TenantNotSet
     */
    public function memberIds(Rules $rules, CarbonImmutable $asOf): array
    {
        return $this->matching($rules, $asOf)->orderBy(self::PROFILE.'.member_id')->pluck(self::PROFILE.'.member_id')->all();
    }

    /**
     * What the matching Members did in the 91 days to the as-of date, for Compare (slice 12, D13): their Visits, the
     * amount collected, how many of them visited, and their Visits by Day Part and by order channel (most first). One
     * query, with the totals as the grouping set without either.
     *
     * @return array{visits: int, collected: int, visitingMembers: int, dayPartVisits: array<string, int>, channelVisits: array<string, int>}
     *
     * @throws TenantNotSet
     */
    public function summary(Rules $rules, CarbonImmutable $asOf): array
    {
        $rows = $this->facts->daily()
            ->whereBetween('business_date', [$this->windowStart($asOf, self::SUMMARY_DAYS), $asOf->toDateString()])
            ->whereIn('member_id', $this->matching($rules, $asOf)->select(self::PROFILE.'.member_id'))
            ->selectRaw('grouping(day_part) = 0 as by_day_part, grouping(channel) = 0 as by_channel, day_part, channel, sum(visits) as visits, sum(collected) as collected, count(distinct member_id) as members')
            ->groupByRaw('grouping sets ((day_part), (channel), ())')
            ->get();
        $total = $rows->first(fn (object $row): bool => ! $row->by_day_part && ! $row->by_channel);

        return [
            'visits' => (int) $total?->visits,
            'collected' => (int) $total?->collected,
            'visitingMembers' => (int) $total?->members,
            'dayPartVisits' => $rows->where('by_day_part', true)
                ->sortBy(fn (object $row): int => array_search(DayPart::from($row->day_part), DayPart::cases(), true))
                ->mapWithKeys(fn (object $row): array => [$row->day_part => (int) $row->visits])
                ->all(),
            'channelVisits' => $rows->where('by_channel', true)
                ->filter(fn (object $row): bool => $row->channel !== null && (int) $row->visits > 0)
                ->sortBy([fn (object $a, object $b): int => (int) $b->visits <=> (int) $a->visits, fn (object $a, object $b): int => strcmp($a->channel, $b->channel)])
                ->mapWithKeys(fn (object $row): array => [$row->channel => (int) $row->visits])
                ->all(),
        ];
    }

    /**
     * The values the builder offers for outlets, channels and order types: those found in the Tenant's facts (D11). An
     * outlet is one ordered at, joined at, or a Member's favourite.
     *
     * @return array{outlets: list<string>, channels: list<string>, orderTypes: list<string>}
     *
     * @throws TenantNotSet
     */
    public function choices(): array
    {
        $distinct = fn (Builder $query, string $column): array => $query->whereNotNull($column)->distinct()->orderBy($column)->pluck($column)->all();

        return [
            'outlets' => collect($distinct($this->facts->daily(), 'outlet_id'))
                ->merge($distinct($this->facts->profiles(), 'joined_outlet_id'))
                ->merge($distinct($this->facts->profiles(), 'favourite_outlet_id'))
                ->unique()->sort()->values()->all(),
            'channels' => $distinct($this->facts->daily(), 'channel'),
            'orderTypes' => $distinct($this->facts->daily(), 'order_type'),
        ];
    }

    /**
     * The matching Members' profile rows, for a caller to select from and group: the customer analytics count a
     * Rhythm's Members through it, so a page and its Segment cannot disagree (slice 12, D9).
     *
     * @throws TenantNotSet
     */
    public function matching(Rules $rules, CarbonImmutable $asOf): Builder
    {
        // An anonymised Member is in no Segment (HITL 10b, ADR-043), though their figures count in the marts.
        $query = $this->facts->profiles()->whereRaw('not '.self::PROFILE.'.anonymised');
        $joined = [];

        foreach ($rules->conditions() as $condition) {
            $alias = $this->windowAlias($condition);

            if ($alias !== null && ! isset($joined[$alias])) {
                $query->leftJoinSub($this->window($condition, $asOf), $alias, "{$alias}.member_id", '=', self::PROFILE.'.member_id');
                $joined[$alias] = true;
            }
        }

        foreach ($rules->lines as $line) {
            [$sql, $bindings] = is_array($line) ? $this->anyOf($line, $asOf) : $this->predicate($line, $asOf);
            $query->whereRaw("({$sql})", $bindings);
        }

        return $query;
    }

    /**
     * @param  list<Condition>  $group
     * @return array{string, list<mixed>}
     */
    private function anyOf(array $group, CarbonImmutable $asOf): array
    {
        $predicates = array_map(fn (Condition $condition): array => $this->predicate($condition, $asOf), $group);

        return [
            '('.implode(') or (', array_column($predicates, 0)).')',
            array_merge(...array_column($predicates, 1)),
        ];
    }

    /**
     * The join a condition reads from, named by what it sums and its window, so conditions on one window share it.
     */
    private function windowAlias(Condition $condition): ?string
    {
        return match ($condition->fact) {
            Fact::Visits, Fact::Spend, Fact::AverageSpend => $condition->days === null ? null : "visits_{$condition->days}",
            Fact::PointsEarned, Fact::PointsRedeemed => 'points_'.($condition->days ?? 'ever'),
            Fact::PointsExpiring => "expiring_{$condition->days}",
            default => null,
        };
    }

    private function window(Condition $condition, CarbonImmutable $asOf): Builder
    {
        return match ($condition->fact) {
            Fact::Visits, Fact::Spend, Fact::AverageSpend => $this->facts->daily()
                ->whereBetween('business_date', [$this->windowStart($asOf, (int) $condition->days), $asOf->toDateString()])
                ->groupBy('member_id')
                ->selectRaw('member_id, sum(visits) as visits, sum(collected) as collected'),
            Fact::PointsEarned, Fact::PointsRedeemed => $this->facts->pointsDaily()
                ->when($condition->days !== null, fn (Builder $query) => $query->where('business_date', '>=', $this->windowStart($asOf, (int) $condition->days)))
                ->where('business_date', '<=', $asOf->toDateString())
                ->groupBy('member_id')
                ->selectRaw('member_id, sum(points_earned) as earned, sum(points_redeemed) as redeemed'),
            Fact::PointsExpiring => $this->facts->pointsExpiring()
                ->where('expires_on', '>', $asOf->toDateString())
                ->where('expires_on', '<=', $asOf->addDays((int) $condition->days)->toDateString())
                ->groupBy('member_id')
                ->selectRaw('member_id, sum(points) as points'),
        };
    }

    /**
     * @return array{string, list<mixed>}
     */
    private function predicate(Condition $condition, CarbonImmutable $asOf): array
    {
        $window = $this->windowAlias($condition);

        return match ($condition->fact) {
            Fact::LastVisit => $this->date('last_visit_on', $condition, $asOf),
            Fact::FirstVisit => $this->date('first_visit_on', $condition, $asOf),
            Fact::Joined => $this->date('joined_on', $condition, $asOf),
            Fact::TierReached => $this->date('tier_reached_on', $condition, $asOf),

            Fact::Visits => $this->number($window === null ? $this->column('visits_total') : "coalesce(\"{$window}\".visits, 0)", $condition),
            Fact::Spend => $this->number($window === null ? $this->column('collected_total') : "coalesce(\"{$window}\".collected, 0)", $condition),
            // No Visit in the window means no average, so the condition does not match.
            Fact::AverageSpend => $this->number("\"{$window}\".collected::numeric / nullif(\"{$window}\".visits, 0)", $condition),
            Fact::PointsBalance => $this->number($this->column('points_balance'), $condition),
            Fact::PointsEarned => $this->number("coalesce(\"{$window}\".earned, 0)", $condition),
            Fact::PointsRedeemed => $this->number("coalesce(\"{$window}\".redeemed, 0)", $condition),
            Fact::PointsExpiring => $this->number("coalesce(\"{$window}\".points, 0)", $condition),
            Fact::TopOutletShare => $this->number($this->column('top_outlet_share').' * 100', $condition),
            // The mart keeps one decimal; rules compare whole days, so bands such as 8–14 leave no gaps.
            Fact::UsualGapDays => $condition->operator === Operator::Unknown
                ? [$this->column('usual_gap_days').' is null', []]
                : $this->number('round('.$this->column('usual_gap_days').')', $condition),

            Fact::VisitCadence => $this->cadence($condition),
            Fact::LifecycleStage => $this->anyValue('lifecycle_stage', $condition),
            Fact::FavouriteOutlet => $this->anyValue('favourite_outlet_id', $condition),
            Fact::MainChannel => $this->anyValue('main_channel', $condition),
            Fact::MainOrderType => $this->anyValue('main_order_type', $condition),
            Fact::MainDayPart => $this->anyValue('main_day_part', $condition),
            Fact::JoinedOutlet => $this->anyValue('joined_outlet_id', $condition),
            Fact::Tier => $this->tier($condition),
            Fact::VisitedOutlet => $this->visitedOutlet($condition, $asOf),

            Fact::BirthdayMonth => $condition->operator === Operator::CurrentMonth
                ? [$this->column('birth_month').' = ?', [$asOf->addDay()->month]]
                : $this->anyValue('birth_month', $condition),
            Fact::Consent => [($condition->operator === Operator::Granted ? '' : 'not ').$this->column("consent_{$condition->value}"), []],
            Fact::ProfileComplete => [($condition->operator === Operator::Yes ? '' : 'not ').$this->column('profile_complete'), []],
        };
    }

    /**
     * @return array{string, list<mixed>}
     */
    private function date(string $column, Condition $condition, CarbonImmutable $asOf): array
    {
        return match ($condition->operator) {
            Operator::Within => [$this->column($column).' >= ?', [$this->windowStart($asOf, (int) $condition->days)]],
            Operator::NotWithin => [$this->column($column).' < ?', [$this->windowStart($asOf, (int) $condition->days)]],
            Operator::Never => [$this->column($column).' is null', []],
        };
    }

    /**
     * @return array{string, list<mixed>}
     */
    private function number(string $expression, Condition $condition): array
    {
        return match ($condition->operator) {
            Operator::AtLeast => ["{$expression} >= ?", [$condition->value]],
            Operator::AtMost => ["{$expression} <= ?", [$condition->value]],
            Operator::Equals => ["{$expression} = ?", [$condition->value]],
            Operator::Between => ["{$expression} between ? and ?", $condition->value],
        };
    }

    /**
     * @return array{string, list<mixed>}
     */
    private function anyValue(string $column, Condition $condition): array
    {
        /** @var list<int|string> $values */
        $values = $condition->value;

        // Any of nothing matches no one (a Campaign's Preferred Outlet with none chosen yet), never `in ()`.
        if ($values === []) {
            return ['false', []];
        }

        $in = $condition->operator === Operator::NoneOf ? 'not in' : 'in';

        // A Member with no value is in neither: SQL's `null not in (…)` is not true, so "none of" needs a value.
        return [$this->column($column)." {$in} (".implode(', ', array_fill(0, count($values), '?')).')', $values];
    }

    /**
     * The Member's Visit Cadence, their Usual Gap's band by `Rhythm`'s own conditions, so the Prebuilt Segment and the
     * pages' cadences are always the same Members. Every Member has one, Rhythm Not Yet Known included.
     *
     * @return array{string, list<mixed>}
     */
    private function cadence(Condition $condition): array
    {
        /** @var list<string> $values */
        $values = $condition->value;
        $in = $condition->operator === Operator::NoneOf ? 'not in' : 'in';

        return $values === []
            ? ['false', []]
            : ['('.Rhythm::sql($this->column('usual_gap_days')).") {$in} (".implode(', ', array_fill(0, count($values), '?')).')', $values];
    }

    /**
     * A Member with no tier recorded is at the programme's lowest tier, as the CDP shows them (8a2): in "any of" the
     * lowest, and in "none of" tiers without it.
     *
     * @return array{string, list<mixed>}
     */
    private function tier(Condition $condition): array
    {
        [$sql, $bindings] = $this->anyValue('tier', $condition);
        $lowest = $this->tiers->current()[0]['code'] ?? null;
        $lowestChosen = in_array($lowest, (array) $condition->value, true);
        $noneOf = $condition->operator === Operator::NoneOf;

        return $lowestChosen !== $noneOf && $lowest !== null
            ? ["{$sql} or ".$this->column('tier').' is null', $bindings]
            : [$sql, $bindings];
    }

    /**
     * @return array{string, list<mixed>}
     */
    private function visitedOutlet(Condition $condition, CarbonImmutable $asOf): array
    {
        $visits = $this->facts->daily()
            ->selectRaw('1')
            ->whereColumn(MemberFacts::DAILY.'.member_id', self::PROFILE.'.member_id')
            ->whereBetween('business_date', [$this->windowStart($asOf, (int) $condition->days), $asOf->toDateString()])
            ->whereIn('outlet_id', (array) $condition->value)
            ->where('visits', '>', 0);

        return ['exists ('.$visits->toSql().')', $visits->getBindings()];
    }

    /**
     * The first day of the last N days, counting the as-of date as the Nth.
     */
    private function windowStart(CarbonImmutable $asOf, int $days): string
    {
        return $asOf->subDays($days - 1)->toDateString();
    }

    private function column(string $name): string
    {
        return '"'.self::PROFILE.'"."'.$name.'"';
    }
}
