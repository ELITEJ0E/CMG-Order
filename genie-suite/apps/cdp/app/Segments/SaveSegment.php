<?php

namespace App\Segments;

use App\Changes\CdpChangeLog;
use App\Customer\Changes\ChangeArea;
use App\Models\User;
use App\Warehouse\FactsAsOf;
use Illuminate\Database\QueryException;
use LogicException;

/**
 * Creates and edits a Tenant's own Segments (D5). A save that changes the rules adds the next version; a rename or a
 * new description adds none. Prebuilt Segments are Genie's (D7), so staff only duplicate them: Duplicate opens the
 * builder on an unsaved copy, and its save is a create that names the Segment it copied (`$copyOf`). Each
 * save is in the Change Log (HITL 64): the name, the description, and the rules with their version when they change.
 * A new Segment's first run is queued as it is saved, so its page fills in without waiting for `segments:evaluate`.
 */
final class SaveSegment
{
    public function __construct(private readonly CdpChangeLog $log) {}

    public function create(string $name, ?string $description, Rules $rules, User $user, ?Segment $copyOf = null): Segment
    {
        $segment = $this->log->together(function () use ($name, $description, $rules, $user, $copyOf): Segment {
            $segment = Segment::query()->create(['name' => $name, 'description' => $description, 'created_by' => $user->id]);
            $version = $this->addVersion($segment, 1, $rules, $user);

            $this->log->record($user->id, ChangeArea::Segments, $copyOf === null ? 'segment.create' : 'segment.duplicate', self::subject($segment), [
                ...($copyOf === null ? [] : ['copy_of' => [null, $copyOf->displayName()]]),
                'name' => [null, $name],
                ...($description === null || $description === '' ? [] : ['description' => [null, $description]]),
                'rules' => [null, $version->rules],
                'version' => [null, 1],
            ]);

            return $segment;
        });

        self::queueFirstRun($segment);

        return $segment;
    }

    /**
     * Queues the new Segment's first run (EvaluateSegment), once the save has committed, so the scheduler's next
     * `segments:evaluate` is not what it waits for. Before the first nightly build there is nothing to run it on, and
     * `segments:evaluate` queues it after that build. A warehouse that cannot be read just now does not stop it: the
     * job's retries wait it out.
     */
    private static function queueFirstRun(Segment $segment): void
    {
        try {
            $facts = FactsAsOf::latest() !== null;
        } catch (QueryException) {
            $facts = true;
        }

        if ($facts) {
            EvaluateSegment::dispatch($segment->tenant_id, $segment->id)->afterCommit();
        }
    }

    /**
     * @return int the Segment's latest version after the save
     */
    public function update(Segment $segment, string $name, ?string $description, Rules $rules, User $user): int
    {
        return $this->log->together(function () use ($segment, $name, $description, $rules, $user): int {
            // Two saves at once must not both add the same version.
            $segment = Segment::query()->with('latestVersion')->lockForUpdate()->findOrFail($segment->id);

            if ($segment->isPrebuilt() || $segment->isArchived()) {
                throw new LogicException('Only a Tenant\'s own Segments that are not archived can be edited.');
            }

            $segment->fill(['name' => $name, 'description' => $description])->save();
            $latest = $segment->latestVersion;
            $changes = [];

            foreach (['name', 'description'] as $field) {
                if ($segment->wasChanged($field)) {
                    $changes[$field] = [$segment->getPrevious()[$field] ?? null, $segment->getAttribute($field)];
                }
            }

            $version = $latest->version;

            if (! $latest->rules()->equals($rules)) {
                $added = $this->addVersion($segment, $latest->version + 1, $rules, $user);
                $version = $added->version;
                $changes += ['rules' => [$latest->rules, $added->rules], 'version' => [$latest->version, $version]];
            }

            if ($changes !== []) {
                $this->log->record($user->id, ChangeArea::Segments, 'segment.update', self::subject($segment), $changes);
            }

            return $version;
        });
    }

    /**
     * Archives or restores the Segment, in the Change Log. Nothing is logged when it already was.
     */
    public function archive(Segment $segment, bool $archived, User $user): void
    {
        $this->log->together(function () use ($segment, $archived, $user): void {
            $segment->forceFill(['archived_at' => $archived ? ($segment->archived_at ?? now()) : null])->save();

            if ($segment->wasChanged('archived_at')) {
                $this->log->record($user->id, ChangeArea::Segments, $archived ? 'segment.archive' : 'segment.restore', self::subject($segment), [
                    'status' => $archived ? ['active', 'archived'] : ['archived', 'active'],
                ]);
            }
        });
    }

    /**
     * The Segment as the Change Log names it.
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private static function subject(Segment $segment): array
    {
        return ['segment', $segment->id, $segment->displayName()];
    }

    private function addVersion(Segment $segment, int $version, Rules $rules, User $user): SegmentVersion
    {
        return $segment->versions()->create([
            'tenant_id' => $segment->tenant_id,
            'version' => $version,
            'rules' => $rules->toArray(),
            'user_id' => $user->id,
            'created_at' => now(),
        ]);
    }

    /**
     * A copy's name in the builder (CDP prototype v1.1 `builder.html`): "Copy of Lapsing", or "Copy of Lapsing (2)"
     * when that is taken, so Save is not refused for the name.
     */
    public static function copyName(string $name): string
    {
        $candidate = __('Copy of :name', ['name' => $name]);

        for ($number = 2; self::nameTaken(mb_substr($candidate, 0, 100)); $number++) {
            $candidate = __('Copy of :name (:number)', ['name' => $name, 'number' => $number]);
        }

        return mb_substr($candidate, 0, 100);
    }

    /**
     * Whether one of the Tenant's own Segments that is not archived has the name, whatever the case.
     */
    public static function nameTaken(string $name, ?int $except = null): bool
    {
        return Segment::query()
            ->active()
            ->whereNull('prebuilt_key')
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->exists();
    }
}
