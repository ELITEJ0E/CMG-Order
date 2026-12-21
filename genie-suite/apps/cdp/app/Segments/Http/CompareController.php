<?php

namespace App\Segments\Http;

use App\Analytics\BucketRules;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Segments\Segment;
use App\Segments\SegmentComparison;
use Genie\Auth\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Segment Performance (slice 12, D11, D13, D15; CDP hi-fi `segments.html`), readable with `cdp.view`: the Segments
 * ranked, the Visit Cadences, the map of Visits a Month against Average Order, and up to four side by side. All
 * Segments and the builder need `segments.build`, so only then do rows open a Segment.
 */
final class CompareController
{
    /** Compare Segments holds this many at most (CDP prototype v1.1 `compare-segments.html`). */
    public const SIDE_BY_SIDE = 4;

    public function index(SegmentComparison $comparison, BucketRules $buckets): Response
    {
        $canBuild = Gate::allows(Permission::BuildSegments->value);
        $read = $comparison->read();

        return Inertia::render('Segments/Compare', [
            ...$read,
            // Each cadence opens its Prebuilt Segment, or the builder filled in with its rule.
            'cadences' => $read['cadences'] === null ? null : array_map(fn (array $cadence): array => [
                'key' => $cadence['rhythm']->value,
                'members' => $cadence['members'],
                'salesPerMonth' => $cadence['salesPerMonth'],
                'href' => $canBuild ? $buckets->link(null, $cadence['rhythm'])['href'] : null,
            ], $read['cadences']),
            'canBuild' => $canBuild,
        ]);
    }

    /**
     * Compare Segments (CDP prototype v1.1 `compare-segments.html`): two to four Segments side by side, from `?s=` (their
     * IDs, comma-separated), each with its rule and its latest run's Members, Visits a Month, Average Order and Sales a
     * Month, every bar scaled to the largest of all the Segments. Without `?s=`, or with none the Tenant has that is
     * not archived, the three largest with figures, as Segment Performance's Compare opens (DV-29b). Readable with
     * `cdp.view`; a Segment's name opens it only for staff with `segments.build`.
     */
    public function sideBySide(Request $request, SegmentComparison $comparison, ProgrammeTiers $tiers): Response
    {
        $read = $comparison->read();
        $rows = collect($read['segments']);
        $asked = collect(explode(',', (string) $request->query('s')))
            ->map(fn (string $id): int => (int) trim($id))
            ->filter(fn (int $id): bool => $rows->contains('id', $id))
            ->unique()
            ->take(self::SIDE_BY_SIDE)
            ->values();
        $picked = $asked->isNotEmpty()
            ? $asked->map(fn (int $id): array => $rows->firstWhere('id', $id))
            : $rows->filter(fn (array $row): bool => $row['figures'] && ($row['members'] ?? 0) > 0 && $row['visitsPerMonth'] !== null)->take(3)->values();
        $rules = Segment::query()->with('latestVersion')->findMany($picked->pluck('id'))
            ->mapWithKeys(fn (Segment $segment): array => [$segment->id => $segment->latestVersion->rules()->toArray()]);
        $largest = fn (string $figure): float => (float) ($rows->max($figure) ?? 0);

        return Inertia::render('Segments/SideBySide', [
            'segments' => $picked->map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
                'rules' => $rules[$row['id']],
                'members' => $row['members'],
                'visitsPerMonth' => $row['visitsPerMonth'],
                'spendPerVisit' => $row['spendPerVisit'],
                'salesPerMonth' => $row['salesPerMonth'],
                'asOf' => $row['asOf'],
            ])->all(),
            'largest' => [
                'members' => $largest('members'),
                'visitsPerMonth' => $largest('visitsPerMonth'),
                'spendPerVisit' => $largest('spendPerVisit'),
                'salesPerMonth' => $largest('salesPerMonth'),
            ],
            'tiers' => collect($tiers->current())->pluck('name', 'code')->all(),
            'asOf' => $read['asOf'],
            'canBuild' => Gate::allows(Permission::BuildSegments->value),
        ]);
    }
}
