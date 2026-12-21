<?php

namespace App\Customer\Moments;

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rebuilds Members' rhythms from their POS Orders (slice 10, D13): after seeding, or if the rule changes. It writes no
 * Moments, so no Automation fires for orders it has seen before.
 */
#[Signature('rhythms:rebuild {--tenant= : Only this Tenant}')]
#[Description('Rebuild Members\' rhythms from their POS Orders')]
final class RebuildRhythms extends Command
{
    public function handle(Rhythms $rhythms): int
    {
        Tenant::query()
            ->when($this->option('tenant'), fn ($query, string $tenant) => $query->whereKey((int) $tenant))
            ->pluck('id')
            ->each(function (int $tenantId) use ($rhythms): void {
                $rebuilt = CurrentTenant::run($tenantId, fn (): int => $rhythms->rebuild());
                $this->components->info("Tenant {$tenantId}: {$rebuilt} rhythms.");
            });

        return self::SUCCESS;
    }
}
