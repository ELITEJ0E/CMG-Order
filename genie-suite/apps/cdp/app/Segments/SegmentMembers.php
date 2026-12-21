<?php

namespace App\Segments;

/**
 * Which Members are in which Segments now, for All Members (slice 15, D5): the Segments a page's Members are in, and
 * the Members of the Segments a filter ticks; and for a Voucher whose Members are some Segments' (its Who Can Use It):
 * the Segments to choose from, and which Members are in them. Memberships are the CDP's own, as of the last refresh the
 * Segments ran on (slice 8c, D8), so they are read here and passed to the Customer API as IDs.
 */
final class SegmentMembers
{
    /** The most Members a Segment filter passes to the list (D5): one `uuid[]` of about 1.8 MB. */
    public const int MAX_MEMBERS = 50_000;

    public function __construct(private int $maxMembers = self::MAX_MEMBERS) {}

    /**
     * The current Tenant's Segments that are not archived, by name, for the filter's tick-list.
     *
     * @return list<array{id: int, name: string}>
     */
    public function segments(): array
    {
        return Segment::query()->active()->get()
            ->map(fn (Segment $segment): array => ['id' => $segment->id, 'name' => $segment->displayName()])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * The Members in any of the Segments, or null when they are more than the most a filter passes.
     *
     * @param  list<int>  $segmentIds
     * @return list<string>|null
     */
    public function memberIds(array $segmentIds): ?array
    {
        $ids = SegmentMembership::query()->open()->whereIn('segment_id', $segmentIds)
            ->whereHas('segment', fn ($segment) => $segment->active())
            ->distinct()
            ->limit($this->maxMembers + 1)
            ->pluck('member_id')
            ->all();

        return count($ids) > $this->maxMembers ? null : $ids;
    }

    /**
     * What a Voucher's Who Can Use It offers: the current Tenant's Segments that are not archived, by name, then those
     * of the given ones archived since (the ones a Voucher names, to be taken off), each with how many Members its last
     * run matched (null before its first run).
     *
     * @param  list<int>  $alsoIds
     * @return list<array{id: int, name: string, members: int|null, archived: bool}>
     */
    public function counted(array $alsoIds = []): array
    {
        $segments = array_map(fn (array $segment): array => [...$segment, 'archived' => false], $this->segments());
        $archived = array_values(array_diff($alsoIds, array_column($segments, 'id')));

        if ($archived !== []) {
            foreach (Segment::query()->whereKey($archived)->whereNotNull('archived_at')->get() as $segment) {
                $segments[] = ['id' => $segment->id, 'name' => $segment->displayName(), 'archived' => true];
            }
        }

        $members = SegmentRun::latestMembers(array_column($segments, 'id'));

        return array_map(fn (array $segment): array => [
            'id' => $segment['id'], 'name' => $segment['name'], 'members' => $members[$segment['id']] ?? null, 'archived' => $segment['archived'],
        ], $segments);
    }

    /**
     * The names of these Segments of the current Tenant's, archived or not, by ID: the ones a Voucher names.
     *
     * @param  list<int>  $segmentIds
     * @return array<int, string>
     */
    public function names(array $segmentIds): array
    {
        return $segmentIds === [] ? [] : Segment::query()->whereKey($segmentIds)->get()
            ->mapWithKeys(fn (Segment $segment): array => [$segment->id => $segment->displayName()])
            ->all();
    }

    /**
     * Which of the Members are in any of the Segments now, in the order given: their open memberships, as of each
     * Segment's last run. An archived Segment matches no one, so its memberships close on its next run (EvaluateSegment,
     * which runs it while it has any open); until then they are its last run's.
     *
     * @param  list<int>  $segmentIds
     * @param  list<string>  $memberIds
     * @return list<string>
     */
    public function in(array $segmentIds, array $memberIds): array
    {
        if ($segmentIds === [] || $memberIds === []) {
            return [];
        }

        $in = [];

        foreach (array_chunk($memberIds, 1000) as $chunk) {
            $in += SegmentMembership::query()->open()->whereIn('segment_id', $segmentIds)->whereIn('member_id', $chunk)
                ->distinct()->pluck('member_id')->flip()->all();
        }

        return array_values(array_filter($memberIds, fn (string $id): bool => isset($in[$id])));
    }

    /**
     * The Segments each Member is in now, by Member ID, by name.
     *
     * @param  list<string>  $memberIds
     * @return array<string, list<array{id: int, name: string}>>
     */
    public function of(array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }

        return SegmentMembership::query()->open()->whereIn('member_id', $memberIds)
            ->whereHas('segment', fn ($segment) => $segment->active())
            ->with('segment')
            ->get()
            ->groupBy('member_id')
            ->map(fn ($memberships): array => $memberships
                ->map(fn (SegmentMembership $membership): array => ['id' => $membership->segment_id, 'name' => $membership->segment->displayName()])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all())
            ->all();
    }
}
