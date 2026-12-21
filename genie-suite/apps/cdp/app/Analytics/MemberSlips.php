<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Where Members Slip, on the Recency Distribution's page (CDP hi-fi v1.0 `recency-detail.html`; HITL 3 group A, A7,
 * HITL 19): by outlet and by order channel, each one's Members on the last day of the dates and those who slipped in
 * them, a step down from Active to Lapsing, At risk or Dormant, against the same over the period before. Totals only,
 * never a Member.
 *
 * A Member's outlet is the one they joined at, as New Members counts them (HITL 16); one who joined at no outlet (in
 * the app) is in no outlet's row, as the prototype leaves them out. Their order channel is their first order's, or,
 * before any order, the one they joined through. Both are as the profile has them on the as-of date.
 */
final readonly class MemberSlips
{
    /** The parts it is ranked by, in the prototype's tab order. */
    public const PARTS = ['outlet', 'channel'];

    /** The stages a step down from Active goes to. */
    private const QUIET = ['lapsing', 'at_risk', 'dormant'];

    public function __construct(
        private LifecycleHistory $history,
        private MemberFacts $facts,
    ) {}

    /**
     * @return array<string, list<array{key: string, now: array{members: int, slipping: int}, before: array{members: int, slipping: int}|null}>>
     *
     * @throws TenantNotSet
     */
    public function read(Period $period): array
    {
        $previous = $period->previous();

        return array_combine(self::PARTS, array_map(function (string $part) use ($period, $previous): array {
            $now = $this->by($part, $period->start(), $period->end);
            $before = $previous === null ? null : $this->by($part, ...$previous);
            $keys = array_unique([...array_keys($now), ...array_keys($before ?? [])]);
            sort($keys);

            return array_map(fn (string $key): array => [
                'key' => $key,
                'now' => $now[$key] ?? ['members' => 0, 'slipping' => 0],
                'before' => $before === null ? null : ($before[$key] ?? ['members' => 0, 'slipping' => 0]),
            ], $keys);
        }, self::PARTS));
    }

    /**
     * Each part's Members on the last day (joined by it) and how many of them slipped in the dates.
     *
     * @return array<string, array{members: int, slipping: int}>
     *
     * @throws TenantNotSet
     */
    private function by(string $part, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $profile = MemberFacts::PROFILE;
        $key = match ($part) {
            'outlet' => "{$profile}.joined_outlet_id",
            'channel' => "coalesce({$profile}.first_channel, {$profile}.join_source)",
        };
        $joined = $this->history->stages()->where('started_on', '<=', $to->toDateString())->distinct()->select('member_id');

        return $this->facts->profiles()
            ->joinSub($joined, 'joined', 'joined.member_id', '=', "{$profile}.member_id")
            ->leftJoinSub($this->slipped($from, $to), 'slipped', 'slipped.member_id', '=', "{$profile}.member_id")
            ->whereRaw("{$key} is not null")
            ->groupByRaw($key)
            ->selectRaw("{$key} as key, count(*) as members, count(slipped.member_id) as slipping")
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->key => ['members' => (int) $row->members, 'slipping' => (int) $row->slipping]])
            ->all();
    }

    /**
     * The Members who stepped down from Active in the dates: a stage begun in them, quiet, straight after Active. One
     * row each: `member_id`.
     *
     * @throws TenantNotSet
     */
    private function slipped(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $steps = $this->history->stages()
            ->select('member_id', 'stage', 'started_on')
            ->selectRaw('lag(stage) over (partition by member_id order by started_on) as was');

        return $this->history->stages()->newQuery()
            ->fromSub($steps, 'steps')
            ->where('was', 'active')
            ->whereIn('stage', self::QUIET)
            ->whereBetween('started_on', [$from->toDateString(), $to->toDateString()])
            ->distinct()
            ->select('member_id');
    }
}
