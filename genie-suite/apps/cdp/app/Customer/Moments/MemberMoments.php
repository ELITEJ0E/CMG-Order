<?php

namespace App\Customer\Moments;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\MemberTiers;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Orders\PosOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The current Tenant's Member Moments for the rest of the CDP (slice 10, D12; K8a): Automations read each kind by the
 * days it falls on, ask whether those written ahead still hold when they fall due, and read who is near their next
 * tier, which is a condition rather than a Moment. Nothing personal leaves the Customer API.
 */
final readonly class MemberMoments
{
    public function __construct(private MemberTiers $tiers) {}

    /**
     * Moments of a kind on the days from $from to $to, in order of ID, after $afterId.
     *
     * @return list<array{id: int, member_id: string, occurred_on: string, detail: string|null, created_at: CarbonImmutable}>
     */
    public function on(MomentKind $kind, CarbonImmutable $from, CarbonImmutable $to, int $afterId = 0, int $limit = 1000): array
    {
        return MemberMoment::query()
            ->where('kind', $kind->value)
            ->whereBetween('occurred_on', [$from->toDateString(), $to->toDateString()])
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'member_id', 'occurred_on', 'detail', 'created_at'])
            ->map(fn (MemberMoment $moment): array => [
                'id' => $moment->id,
                'member_id' => $moment->member_id,
                'occurred_on' => $moment->occurred_on->toDateString(),
                'detail' => $moment->detail,
                'created_at' => $moment->created_at->toImmutable(),
            ])
            ->all();
    }

    /**
     * The Members with a Moment of a kind on the days from $from to $to, each once: the builder's month of an
     * Automation's trigger (K8b).
     *
     * @return list<string>
     */
    public function membersOn(MomentKind $kind, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return MemberMoment::query()
            ->where('kind', $kind->value)
            ->whereBetween('occurred_on', [$from->toDateString(), $to->toDateString()])
            ->distinct()
            ->orderBy('member_id')
            ->pluck('member_id')
            ->all();
    }

    /**
     * Of these Moments of a kind, the IDs that still hold (K8a): the Member has not been anonymised; a birthday still
     * falls on its day, the Member's points still expire that day, and a lapse has not been moved on by a Visit since.
     * One written ahead may no longer hold by the time it falls due.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function holding(MomentKind $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = MemberMoment::query()
            ->whereKey($ids)
            ->where('kind', $kind->value)
            ->whereExists(fn (Builder $members) => $members->from('members')
                ->whereColumn('members.tenant_id', 'member_moments.tenant_id')
                ->whereColumn('members.id', 'member_moments.member_id')
                ->whereNull('members.deleted_at')
                ->when($kind === MomentKind::Birthday, fn (Builder $query) => $query->whereRaw(<<<'SQL'
                    extract(month from members.birthday) = extract(month from member_moments.occurred_on)
                    and (
                        extract(day from members.birthday) = extract(day from member_moments.occurred_on)
                        or (
                            extract(month from member_moments.occurred_on) = 2 and extract(day from member_moments.occurred_on) = 28
                            and extract(day from members.birthday) = 29
                            and extract(day from make_date(extract(year from member_moments.occurred_on)::int, 3, 1) - 1) = 28
                        )
                    )
                    SQL)))
            ->when($kind === MomentKind::PointsExpiring, fn ($query) => $query->whereExists(fn (Builder $lots) => $lots->from('point_lots')
                ->whereColumn('point_lots.tenant_id', 'member_moments.tenant_id')
                ->whereColumn('point_lots.member_id', 'member_moments.member_id')
                ->whereColumn('point_lots.expires_on', 'member_moments.occurred_on')
                ->where('point_lots.remaining', '>', 0)))
            ->when($kind === MomentKind::Lapsed, fn ($query) => $query->whereExists(fn (Builder $rhythms) => $rhythms->from('member_rhythms')
                ->whereColumn('member_rhythms.tenant_id', 'member_moments.tenant_id')
                ->whereColumn('member_rhythms.member_id', 'member_moments.member_id')
                ->whereColumn('member_rhythms.lapses_on', 'member_moments.occurred_on')));

        return array_map(intval(...), $query->orderBy('id')->pluck('id')->all());
    }

    /**
     * The Members within `$percent` % of their next tier now (K8a), each with that tier's code; none while loyalty is
     * off.
     *
     * @return list<array{member_id: string, tier: string}>
     */
    public function nearNextTier(int $percent): array
    {
        $programme = ProgrammeVersion::current();

        return $programme->enabled ? $this->tiers->nearNext($programme, $percent, BusinessDay::today()) : [];
    }

    /**
     * What the Customer API holds of each Member's rhythm, for `rhythms:check` to compare with the warehouse: the Usual
     * Gap, the last day visited, Visits, what they spent, and their Lifecycle Stage on `$stageOn` (slice 15, D5).
     *
     * @param  list<string>  $memberIds
     * @return array<string, array{usual_gap_days: string|null, last_visit_on: string, visits: int, spent: int, stage: string}>
     */
    public function rhythms(array $memberIds, CarbonImmutable $stageOn): array
    {
        return MemberRhythm::query()->whereIn('member_id', $memberIds)->get()
            ->mapWithKeys(fn (MemberRhythm $rhythm): array => [$rhythm->member_id => [
                'usual_gap_days' => $rhythm->usual_gap_days,
                'last_visit_on' => $rhythm->last_visit_on->toDateString(),
                'visits' => $rhythm->visits,
                'spent' => $rhythm->spent,
                'stage' => StageRule::of($rhythm->last_visit_on->toImmutable(), $rhythm->usual_gap_days, $stageOn)->value,
            ]])
            ->all();
    }

    /**
     * Which of the Members had an order recorded or changed (completed again, voided, refunded) at or after `$since`:
     * the warehouse may not have seen it yet.
     *
     * @param  list<string>  $memberIds
     * @return list<string>
     */
    public function ordersChangedSince(array $memberIds, CarbonImmutable $since): array
    {
        return PosOrder::query()->whereIn('member_id', $memberIds)->where('updated_at', '>=', $since)
            ->distinct()
            ->pluck('member_id')
            ->all();
    }
}
