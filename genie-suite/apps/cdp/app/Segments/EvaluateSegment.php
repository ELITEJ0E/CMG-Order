<?php

namespace App\Segments;

use App\Tenancy\CurrentTenant;
use App\Warehouse\FactsAsOf;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs one Segment as of the warehouse's latest as-of date and records who entered and left it (slice 8c, D8), and
 * what its Members did for Compare (slice 12, D13), as its Tenant. The latest version runs; an archived Segment matches
 * no one, so its open periods close.
 */
final class EvaluateSegment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Queued again by `segments:evaluate` every 15 minutes, so one per Segment is enough. */
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $tenantId, public readonly int $segmentId) {}

    public function uniqueId(): string
    {
        return (string) $this->segmentId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(SegmentFacts $facts, MembershipHistory $history): void
    {
        CurrentTenant::run($this->tenantId, function () use ($facts, $history): void {
            $asOf = FactsAsOf::latest();
            $segment = Segment::query()->with('latestVersion')->find($this->segmentId);

            if ($asOf === null || $segment === null || MembershipHistory::hasRunSince($segment->id, $asOf->date)) {
                return;
            }

            $version = $segment->latestVersion;
            $rules = $segment->isArchived() ? null : $version->rules();
            $memberIds = $rules === null ? [] : $facts->memberIds($rules, $asOf->date);
            $summary = $rules === null
                ? ['visits' => 0, 'collected' => 0, 'visitingMembers' => 0, 'dayPartVisits' => [], 'channelVisits' => []]
                : $facts->summary($rules, $asOf->date);

            // dbt rebuilds the marts in place: a run that read them across a rebuild would record one date's
            // Members under another, so it waits and runs on the new ones.
            if (FactsAsOf::latest()?->date->equalTo($asOf->date) !== true) {
                $this->release(60);

                return;
            }

            $history->record($segment, $version, $asOf->date, $memberIds, $summary);
        });
    }
}
