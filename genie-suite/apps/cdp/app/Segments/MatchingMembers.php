<?php

namespace App\Segments;

use App\Customer\Members\MemberDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * Who matches a rule, by name (CDP hi-fi v1.0 `builder.html`'s Matching Members and `segment.html`'s Members tab):
 * the facts say who and what they did, the Customer API's directory their name and mobile. Personal data, so callers
 * check `ViewMemberPersonalData` first.
 */
final readonly class MatchingMembers
{
    /** The most Members a search looks among. */
    public const SEARCH_LIMIT = 500;

    /** The most Members a search shows outside the Segment. */
    private const OUTSIDE_SHOWN = 3;

    public function __construct(private SegmentFacts $facts, private MemberDirectory $directory) {}

    /**
     * Up to `$size` matching Members, the most recent visit first; with `$among`, only those Members.
     *
     * @param  list<string>|null  $among
     * @return list<array{id: string, name: string|null, phone: string, lastVisitOn: string|null, stage: string|null, visits: int, spend: int, reachable: bool}>
     */
    public function sample(Rules $rules, CarbonImmutable $asOf, int $size, ?array $among = null): array
    {
        $rows = collect($this->facts->sample($rules, $asOf, $size, $among))->keyBy('memberId');

        return array_map(
            fn (array $member): array => [...$member, ...Arr::except($rows[$member['id']], 'memberId')],
            $this->directory->summaries($rows->keys()->all()),
        );
    }

    /**
     * The Members a search finds, by ID.
     *
     * @return list<string>
     */
    public function search(string $words): array
    {
        return $this->directory->search($words, self::SEARCH_LIMIT);
    }

    /**
     * Up to three of the found Members, each with why they are out (CDP prototype v1.1 `builder.html` `notIn`): an
     * anonymised account (`anonymised`), or the first rule line that keeps them out (`line`, null when they are not in
     * the Member facts yet). When that line is one condition, it comes too (`condition`), with the Member's own value
     * of its fact (`value`, as `SegmentFacts::values()` gives it); a group of "any of" conditions has neither. Found
     * Members who match are left out.
     *
     * @param  list<string>  $found
     * @return list<array{id: string, name: string|null, phone: string, anonymised: bool, line: int|null, condition: array<string, mixed>|null, value: mixed}>
     */
    public function outside(Rules $rules, CarbonImmutable $asOf, array $found): array
    {
        $misses = $this->facts->misses($rules, $asOf, array_slice($found, 0, self::OUTSIDE_SHOWN));
        $anonymised = array_flip($this->facts->anonymised(array_keys($misses)));
        $failed = [];

        foreach ($misses as $id => $line) {
            $condition = $line === null || isset($anonymised[$id]) ? null : $rules->lines[$line];

            if ($condition instanceof Condition) {
                $failed[$line] ??= ['condition' => $condition, 'ids' => []];
                $failed[$line]['ids'][] = (string) $id;
            }
        }

        $values = [];

        foreach ($failed as $line => ['condition' => $condition, 'ids' => $ids]) {
            $values[$line] = $this->facts->values($condition, $asOf, $ids);
        }

        return array_map(function (array $member) use ($misses, $anonymised, $failed, $values): array {
            $line = $misses[$member['id']];
            $out = isset($anonymised[$member['id']]);
            $condition = ! $out && $line !== null && isset($failed[$line]) ? $failed[$line]['condition'] : null;

            return [
                ...$member,
                'anonymised' => $out,
                'line' => $out ? null : $line,
                'condition' => $condition?->toArray(),
                'value' => $condition === null ? null : $values[$line][$member['id']] ?? null,
            ];
        }, $this->directory->summaries(array_map('strval', array_keys($misses))));
    }
}
