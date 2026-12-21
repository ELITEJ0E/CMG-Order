<?php

namespace App\Customer\Moments;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Writes Member Moments (slice 10, D12; K8a). `joined`, `first_visit`, `profile_completed` and `tier_up` are written
 * inside the transaction that caused them, so none is lost or invented; `birthday`, `points_expiring` and `lapsed` by
 * the daily run, birthdays and expiring points up to AHEAD_DAYS ahead, so an Automation can fire days before them.
 * Each is written once.
 */
final class Moments
{
    /** The daily run also writes the days before today, in case a run was missed. */
    public const int CATCH_UP_DAYS = 2;

    /** Birthdays and expiring points are written this far ahead: the most days before them an Automation fires (K8a). */
    public const int AHEAD_DAYS = 60;

    public function record(int $tenantId, string $memberId, MomentKind $kind, CarbonInterface $on, ?string $detail = null): void
    {
        MemberMoment::query()->insertOrIgnore([
            'tenant_id' => $tenantId,
            'member_id' => $memberId,
            'kind' => $kind->value,
            'occurred_on' => CarbonImmutable::instance($on)->setTimezone(BusinessDay::TIMEZONE)->toDateString(),
            'detail' => $detail,
            'created_at' => now(),
        ]);
    }

    /**
     * Writes every Tenant's birthdays and expiring points from the days before $today to AHEAD_DAYS after it, and its
     * lapses on $today and the days before, for Members not deleted.
     *
     * @return array{birthday: int, points_expiring: int, lapsed: int} the Moments written
     */
    public function recordDaily(CarbonImmutable $today): array
    {
        $written = [
            'birthday' => $this->birthdays($today->subDays(self::CATCH_UP_DAYS), $today->addDays(self::AHEAD_DAYS)),
            'points_expiring' => $this->pointsExpiring($today, $today->addDays(self::AHEAD_DAYS)),
            'lapsed' => 0,
        ];

        for ($back = self::CATCH_UP_DAYS; $back >= 0; $back--) {
            $written['lapsed'] += $this->lapses($today->subDays($back));
        }

        return $written;
    }

    /**
     * The birthdays on each day from $from to $to. Those born on 29 February have theirs on the 28th when the year has
     * no 29th.
     */
    private function birthdays(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return CustomerDatabase::connection()->affectingStatement(<<<'SQL'
            insert into member_moments (tenant_id, member_id, kind, occurred_on, created_at)
            select members.tenant_id, members.id, 'birthday', days.day, ?
            from (select series::date as day from generate_series(?::date, ?::date, interval '1 day') as series) as days
            inner join members
                on extract(month from members.birthday) = extract(month from days.day)
                and (
                    extract(day from members.birthday) = extract(day from days.day)
                    or (
                        extract(month from days.day) = 2 and extract(day from days.day) = 28 and extract(day from members.birthday) = 29
                        and extract(day from make_date(extract(year from days.day)::int, 3, 1) - 1) = 28
                    )
                )
            where members.deleted_at is null and members.birthday is not null
            on conflict do nothing
            SQL, [now(), $from->toDateString(), $to->toDateString()]);
    }

    /**
     * One Moment a Member for each day from $from to $to on which some of their points expire (K8a).
     */
    private function pointsExpiring(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return CustomerDatabase::connection()->affectingStatement(<<<'SQL'
            insert into member_moments (tenant_id, member_id, kind, occurred_on, created_at)
            select distinct lots.tenant_id, lots.member_id, 'points_expiring', lots.expires_on, ?::timestamptz
            from point_lots as lots
            inner join members on members.tenant_id = lots.tenant_id and members.id = lots.member_id
            where lots.remaining > 0 and lots.expires_on between ?::date and ?::date and members.deleted_at is null
            on conflict do nothing
            SQL, [now(), $from->toDateString(), $to->toDateString()]);
    }

    private function lapses(CarbonImmutable $day): int
    {
        return CustomerDatabase::connection()->affectingStatement(<<<'SQL'
            insert into member_moments (tenant_id, member_id, kind, occurred_on, created_at)
            select rhythms.tenant_id, rhythms.member_id, 'lapsed', rhythms.lapses_on, ?
            from member_rhythms as rhythms
            inner join members on members.tenant_id = rhythms.tenant_id and members.id = rhythms.member_id
            where rhythms.lapses_on = ?::date and members.deleted_at is null
            on conflict do nothing
            SQL, [now(), $day->toDateString()]);
    }
}
