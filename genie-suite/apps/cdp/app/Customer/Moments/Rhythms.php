<?php

namespace App\Customer\Moments;

use App\Customer\Orders\PosOrder;
use App\Tenancy\CurrentTenant;

/**
 * Keeps each Member's rhythm as their POS Orders stand (slice 10, D13), so a Visit moves the day they would lapse as
 * soon as it arrives. The first day visited is the Member's `first_visit` Moment.
 */
final readonly class Rhythms
{
    public function __construct(private CurrentTenant $tenant, private Moments $moments) {}

    /**
     * Recomputes a Member's rhythm after one of their orders changed, in the transaction that changed it.
     */
    public function follow(string $memberId): void
    {
        $rhythm = $this->store($memberId);

        if ($rhythm !== null) {
            $this->moments->record($this->tenant->id(), $memberId, MomentKind::FirstVisit, $rhythm->firstVisitOn);
        }
    }

    /**
     * Rebuilds the current Tenant's rhythms from their POS Orders, writing no Moments.
     *
     * @return int the Members with a rhythm
     */
    public function rebuild(): int
    {
        $rebuilt = 0;

        MemberRhythm::query()->delete();
        PosOrder::query()->whereNotNull('member_id')->whereNull('voided_at')->distinct()->orderBy('member_id')
            ->pluck('member_id')
            ->each(function (string $memberId) use (&$rebuilt): void {
                $rebuilt += $this->store($memberId) === null ? 0 : 1;
            });

        return $rebuilt;
    }

    private function store(string $memberId): ?Rhythm
    {
        // One row per day visited: its orders not voided and what the Member spent on them, collected less refunded,
        // as dbt's `int_cdp_visits` counts it (slice 15, D5).
        $days = PosOrder::query()->where('member_id', $memberId)->whereNull('voided_at')
            ->groupBy('business_date')
            ->selectRaw('business_date, count(*) as orders, sum(greatest(collected - refunded, 0)) as spent')
            ->toBase()
            ->get();

        if ($days->isEmpty()) {
            MemberRhythm::query()->whereKey($memberId)->delete();

            return null;
        }

        $rhythm = Rhythm::of($days->map(fn (object $day): string => substr((string) $day->business_date, 0, 10))->all());
        MemberRhythm::query()->upsert([[
            'member_id' => $memberId,
            'tenant_id' => $this->tenant->id(),
            'days_visited' => $rhythm->daysVisited,
            'first_visit_on' => $rhythm->firstVisitOn->toDateString(),
            'last_visit_on' => $rhythm->lastVisitOn->toDateString(),
            'usual_gap_days' => $rhythm->usualGapDays,
            'lapses_on' => $rhythm->lapsesOn()?->toDateString(),
            'visits' => (int) $days->sum('orders'),
            'spent' => (int) $days->sum('spent'),
            'updated_at' => now(),
        ]], ['member_id']);

        return $rhythm;
    }
}
