<?php

namespace App\Segments;

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Brings every CDP Tenant's Prebuilt Segments into line with Genie's definitions (D7): a missing one is created at
 * version 1, changed rules add a version, and a key no longer defined archives its Segment. Running it twice changes
 * nothing. It runs on deploy, after migrations, and for a Tenant when the CDP first sees it.
 */
#[Signature('segments:sync-prebuilt {--tenant= : Only this Tenant}')]
#[Description('Bring every Tenant\'s Prebuilt Segments into line with Genie\'s definitions')]
final class SyncPrebuiltSegments extends Command
{
    public function handle(): int
    {
        $tenantIds = Tenant::query()
            ->when($this->option('tenant') !== null, fn ($query) => $query->whereKey((int) $this->option('tenant')))
            ->orderBy('id')
            ->pluck('id');
        $changes = 0;

        foreach ($tenantIds as $tenantId) {
            $changes += self::forTenant($tenantId);
        }

        $this->components->info("Synced the Prebuilt Segments of {$tenantIds->count()} ".str('Tenant')->plural($tenantIds->count()).": {$changes} ".str('change')->plural($changes).'.');

        return self::SUCCESS;
    }

    /**
     * @return int how many Segments were created, given a version, archived or restored
     */
    public static function forTenant(int $tenantId): int
    {
        $definitions = PrebuiltSegments::definitions();

        return CurrentTenant::run($tenantId, fn (): int => DB::transaction(function () use ($definitions): int {
            $existing = Segment::query()->whereNotNull('prebuilt_key')->with('latestVersion')->lockForUpdate()->get()->keyBy('prebuilt_key');
            $changes = 0;

            foreach ($definitions as $key => $rules) {
                $segment = $existing[$key] ?? null;
                $details = ['name' => PrebuiltSegments::name($key, 'en'), 'description' => PrebuiltSegments::description($key, 'en')];

                if ($segment === null) {
                    $segment = Segment::query()->create(['prebuilt_key' => $key, ...$details]);
                    $segment->versions()->create(['tenant_id' => $segment->tenant_id, 'version' => 1, 'rules' => $rules->toArray(), 'created_at' => now()]);
                    $changes++;

                    continue;
                }

                $changed = $segment->isArchived() || ! $segment->rules()->equals($rules);
                $segment->fill([...$details, 'archived_at' => null])->save();

                if (! $segment->rules()->equals($rules)) {
                    $segment->versions()->create([
                        'tenant_id' => $segment->tenant_id,
                        'version' => $segment->latestVersion->version + 1,
                        'rules' => $rules->toArray(),
                        'created_at' => now(),
                    ]);
                }

                $changes += (int) $changed;
            }

            // toBase(): an Eloquent collection's except() goes by primary key, not by the keys keyBy() gave.
            foreach ($existing->toBase()->except(array_keys($definitions))->reject->isArchived() as $removed) {
                $removed->forceFill(['archived_at' => now()])->save();
                $changes++;
            }

            return $changes;
        }));
    }
}
