<?php

namespace App\DemoTenants;

use Database\Seeders\DemoTenantSeeder;
use Genie\TenantGenerator\Core\Registry\InvalidRegistry;
use Genie\TenantGenerator\Core\Registry\Registry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Empties a Demo Tenant in the CDP, so DemoTenantSeeder can seed it again: its Members and POS Orders and what the
 * seeder wrote with them. The Tenant and its Segments stay (a Segment's versions refuse deletes). Only for a Demo
 * Tenant the Registry names (demo-tenants.yaml), whose IDs start at 9001; never in production. The warehouse's
 * raw_cdp keeps its copies of these rows until the data pipeline runner's `cdp reset_tenant` empties them, then builds
 * the marts: bin/demo-tenant reset requests that run next, and this command's output says how to request it by hand.
 */
#[Signature('demo-tenant:reset
    {name : A Demo Tenant the Registry names}
    {--registry= : The Registry file (default: demo-tenants.yaml in the repo root)}')]
#[Description('Delete a Demo Tenant\'s Members and orders from the CDP, keeping the Tenant')]
final class ResetDemoTenant extends Command
{
    public function handle(DemoTenantSeeder $seeder): int
    {
        try {
            DemoTenantSeeder::refuseUnlessAvailable();
            $registry = $this->option('registry') ? Registry::fromFile((string) $this->option('registry')) : Registry::find(base_path());
            $entry = $registry->entry((string) $this->argument('name'));
            $deleted = $seeder->resetTenant($entry->tenantId);
        } catch (RuntimeException|InvalidRegistry $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Reset Demo Tenant '{$entry->name}' (Tenant {$entry->tenantId}) in the CDP.");
        foreach ($deleted as $table => $rows) {
            $this->components->twoColumnDetail($table, (string) $rows);
        }
        $this->newLine();
        $this->line("The warehouse's raw_cdp still holds the old rows, and a CDP build would bring them back into the marts. The data pipeline runner's cdp reset_tenant empties them, then builds (bin/demo-tenant reset requests it). By hand, from data-pipeline/:");
        $this->line("  uv run python -m runner request cdp reset_tenant --tenant-id {$entry->tenantId} --wait");

        return self::SUCCESS;
    }
}
