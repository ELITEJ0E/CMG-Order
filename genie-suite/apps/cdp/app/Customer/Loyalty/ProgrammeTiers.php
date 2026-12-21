<?php

namespace App\Customer\Loyalty;

use App\Customer\Members\Member;

/**
 * The current Tenant's tiers, for the rest of the CDP: one of the Customer API's two read classes for it (slice
 * 8b), with MemberDirectory. Segments offer them as the values of the tier fact.
 */
final class ProgrammeTiers
{
    /**
     * The programme's tiers now, lowest first. A Member with no tier recorded is at the first.
     *
     * @return list<array{code: string, name: string}>
     */
    public function current(): array
    {
        return array_map(
            fn (Tier $tier): array => ['code' => $tier->code, 'name' => $tier->name],
            ProgrammeVersion::current()->tierList(),
        );
    }

    /**
     * How many Members are on each of the programme's tiers now, by code. A Member with no tier recorded is at the
     * first. One on a tier the programme no longer has takes the tier their spending gives at the next daily review
     * (R11), and is not counted until then.
     *
     * @return array<string, int>
     */
    public function members(): array
    {
        $tiers = ProgrammeVersion::current()->tierList();
        $counts = Member::query()->toBase()
            ->leftJoin('member_points', fn ($join) => $join->on('member_points.tenant_id', '=', 'members.tenant_id')->on('member_points.member_id', '=', 'members.id'))
            ->groupBy('member_points.tier')
            ->selectRaw('member_points.tier as tier, count(*) as members')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->tier => (int) $row->members]);

        $members = [];

        foreach ($tiers as $index => $tier) {
            $members[$tier->code] = ($counts[$tier->code] ?? 0) + ($index === 0 ? ($counts[''] ?? 0) : 0);
        }

        return $members;
    }

    /**
     * The tier each Member is on now, by Member ID, as members() counts them: the code recorded, or the first tier's
     * when none is. A code the programme no longer has is kept, so it matches none of its tiers.
     *
     * @param  list<string>  $memberIds
     * @return array<string, string>
     */
    public function of(array $memberIds): array
    {
        $first = ProgrammeVersion::current()->tierList()[0]->code ?? '';
        $recorded = [];

        foreach (array_chunk($memberIds, 1000) as $chunk) {
            $recorded += MemberPoints::query()->whereIn('member_id', $chunk)->whereNotNull('tier')->pluck('tier', 'member_id')->all();
        }

        $tiers = [];

        foreach ($memberIds as $memberId) {
            $tiers[$memberId] = $recorded[$memberId] ?? $first;
        }

        return $tiers;
    }
}
