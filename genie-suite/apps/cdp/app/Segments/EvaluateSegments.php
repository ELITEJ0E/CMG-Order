<?php

namespace App\Segments;

use App\Warehouse\FactsAsOf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;

/**
 * Queues a run of every Segment that has not run for the warehouse's latest as-of date (slice 8c, D8), for every
 * Tenant. Scheduled every 15 minutes, so the runs follow each night's refresh whenever it finishes; between
 * refreshes it queues nothing. Archived Segments run only while they still have open periods, to close them.
 */
#[Signature('segments:evaluate')]
#[Description('Queue a run of each Segment that has not run for the latest Member facts')]
final class EvaluateSegments extends Command
{
    public function handle(): int
    {
        $asOf = FactsAsOf::latest();

        if ($asOf === null) {
            $this->components->info('The Member facts have not been built yet: nothing to run.');

            return self::SUCCESS;
        }

        $segments = Segment::query()->withoutGlobalScope('tenant')
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhereExists(fn (Builder $open) => $open
                ->from('segment_memberships')->whereColumn('segment_memberships.segment_id', 'segments.id')->whereNull('exited_on')))
            ->whereNotExists(fn (Builder $run) => $run
                ->from('segment_runs')->whereColumn('segment_runs.segment_id', 'segments.id')->where('as_of_date', '>=', $asOf->date->toDateString()))
            ->orderBy('id')
            ->get(['id', 'tenant_id']);

        foreach ($segments as $segment) {
            EvaluateSegment::dispatch($segment->tenant_id, $segment->id);
        }

        $this->components->info("Queued {$segments->count()} ".str('Segment')->plural($segments->count())." as of {$asOf->date->toDateString()}.");

        return self::SUCCESS;
    }
}
