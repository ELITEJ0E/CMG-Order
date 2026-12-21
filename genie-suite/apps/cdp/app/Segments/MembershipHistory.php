<?php

namespace App\Segments;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records a Segment's run for one as-of date (slice 8c, D8): a period opens for each Member who matches and had none
 * open, and the open periods of Members who no longer match close on that date. The run keeps what those Members did,
 * for Compare (slice 12, D13). One run per Segment and date, in one
 * transaction, so a run that fails leaves nothing behind and the next one starts from the same history.
 */
final class MembershipHistory
{
    private const int CHUNK = 1000;

    /**
     * @param  list<string>  $memberIds  the Members matching `$version` as of `$asOf`
     * @param  array{visits: int, collected: int, visitingMembers: int, dayPartVisits: array<string, int>, channelVisits: array<string, int>}  $summary  theirs, as SegmentFacts::summary() gives it
     * @return SegmentRun|null null when the Segment has already run for this date or a later one
     */
    public function record(Segment $segment, SegmentVersion $version, CarbonImmutable $asOf, array $memberIds, array $summary): ?SegmentRun
    {
        return DB::transaction(function () use ($segment, $version, $asOf, $memberIds, $summary): ?SegmentRun {
            // Runs of one Segment take turns, so two jobs for the same date cannot both pass the check below.
            Segment::query()->whereKey($segment->id)->lockForUpdate()->first();

            if (self::hasRunSince($segment->id, $asOf)) {
                return null;
            }

            DB::statement('drop table if exists pg_temp.segment_matches');
            DB::statement('create temporary table segment_matches (member_id uuid primary key) on commit drop');

            foreach (array_chunk($memberIds, self::CHUNK) as $chunk) {
                DB::table('segment_matches')->insert(array_map(fn (string $id): array => ['member_id' => $id], $chunk));
            }

            $now = now();
            $exited = DB::update(<<<'SQL'
                update segment_memberships set exited_on = ?, updated_at = ?
                where segment_id = ? and exited_on is null
                    and not exists (select from segment_matches m where m.member_id = segment_memberships.member_id)
                SQL, [$asOf->toDateString(), $now, $segment->id]);
            $entered = DB::affectingStatement(<<<'SQL'
                insert into segment_memberships (tenant_id, segment_id, member_id, entered_on, entered_version_id, updated_at)
                select ?, ?, m.member_id, ?, ?, ? from segment_matches m
                where not exists (
                    select from segment_memberships s where s.segment_id = ? and s.member_id = m.member_id and s.exited_on is null
                )
                SQL, [$segment->tenant_id, $segment->id, $asOf->toDateString(), $version->id, $now, $segment->id]);

            return SegmentRun::query()->create([
                'segment_id' => $segment->id,
                'segment_version_id' => $version->id,
                'as_of_date' => $asOf->toDateString(),
                'members' => count($memberIds),
                'entered' => $entered,
                'exited' => $exited,
                'visits' => $summary['visits'],
                'collected' => $summary['collected'],
                'visiting_members' => $summary['visitingMembers'],
                'day_part_visits' => $summary['dayPartVisits'],
                'channel_visits' => $summary['channelVisits'],
                'ran_at' => $now,
            ]);
        });
    }

    public static function hasRunSince(int $segmentId, CarbonImmutable $asOf): bool
    {
        return SegmentRun::query()->where('segment_id', $segmentId)->where('as_of_date', '>=', $asOf->toDateString())->exists();
    }
}
