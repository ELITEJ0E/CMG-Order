<?php

namespace App\Customer\Loyalty;

use App\Customer\Members\Member;
use Carbon\CarbonImmutable;

/**
 * Who Would Move (CDP hi-fi `edit-tier.html`, HITL 40): how today's Members would sit on tiers staff are drafting, in
 * counts only. Each Member is on the tier the programme gave them, or, without one yet, the tier their points give now;
 * the draft places them by their qualifying points in the period it counts. A Member on a tier the draft drops is on
 * none of the draft's, so moves into the tier their points give.
 */
final class WhoWouldMove
{
    public function __construct(private readonly MemberTiers $tiers) {}

    /**
     * For each draft tier, in the draft's order: how many Members would move up into it (on their next order), move
     * down from it (at their next review), stay on it, and move past it to a higher one (on their next order).
     *
     * @param  list<array{code: string|null, from_points: int}>  $draft  ascending, the first from 0
     * @return list<array{up: int, down: int, stay: int, past: int}>
     */
    public function counts(ProgrammeVersion $programme, array $draft, TierPeriod $period, CarbonImmutable $today): array
    {
        $points = 'coalesce(qualifying.points, 0)';
        $bindings = [];
        $codes = array_filter(array_column($draft, 'code'), fn (?string $code): bool => $code !== null);
        $at = '-1';

        if ($codes !== []) {
            // Where the Member is now, as a code: theirs, or the one the programme's thresholds give their points…
            $at = 'case coalesce(member_points.tier, case';
            foreach (array_reverse($programme->tierList()) as $tier) {
                $at .= " when {$points} >= ? then ?";
                array_push($bindings, $tier->fromPoints, $tier->code);
            }
            $at .= ' end)';

            // …as a place in the draft's order, -1 when the draft has no such tier.
            foreach ($codes as $index => $code) {
                $at .= ' when ? then '.(int) $index;
                $bindings[] = $code;
            }
            $at .= ' else -1 end';
        }

        // Where the draft places their points.
        $to = 'case';
        foreach (array_reverse($draft, true) as $index => $tier) {
            $to .= " when {$points} >= ? then ".(int) $index;
            $bindings[] = $tier['from_points'];
        }
        $to .= ' else 0 end';

        $places = Member::query()
            ->leftJoin('member_points', fn ($join) => $join->on('member_points.member_id', '=', 'members.id')->on('member_points.tenant_id', '=', 'members.tenant_id'))
            ->leftJoinSub($this->tiers->qualifyingAll($period, $today), 'qualifying', 'qualifying.member_id', '=', 'members.id')
            ->toBase()
            ->selectRaw("{$at} as at, {$to} as goes_to, count(*) as members", $bindings)
            ->groupByRaw('1, 2')
            ->get();

        $counts = array_fill(0, count($draft), ['up' => 0, 'down' => 0, 'stay' => 0, 'past' => 0]);

        foreach ($places as $place) {
            [$at, $goesTo, $members] = [(int) $place->at, (int) $place->goes_to, (int) $place->members];

            if ($at === $goesTo) {
                $counts[$at]['stay'] += $members;

                continue;
            }

            if ($at >= 0) {
                $counts[$at][$goesTo < $at ? 'down' : 'past'] += $members;
            }

            if ($goesTo > $at) {
                $counts[$goesTo]['up'] += $members;
            }
        }

        return $counts;
    }
}
