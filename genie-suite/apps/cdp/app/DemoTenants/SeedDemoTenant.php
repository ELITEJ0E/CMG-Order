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
 * Loads one Demo Tenant the Registry names (demo-tenants.yaml) into the CDP from its generated files, or extends it
 * with the days after its latest loaded one: what DemoTenantSeeder says. Only the Demo named: the Registry's others
 * may have no files here. Never in production. bin/demo-tenant up runs it, then builds the CDP's warehouse.
 */
#[Signature('demo-tenant:seed
    {name : A Demo Tenant the Registry names}
    {--registry= : The Registry file (default: demo-tenants.yaml in the repo root)}')]
#[Description('Load a Demo Tenant\'s Members and orders into the CDP from its generated files, or add its new days')]
final class SeedDemoTenant extends Command
{
    public function handle(DemoTenantSeeder $seeder): int
    {
        try {
            DemoTenantSeeder::refuseUnlessAvailable();
            $registry = $this->option('registry') ? Registry::fromFile((string) $this->option('registry')) : Registry::find(base_path());
            $seeder->setCommand($this)->seedEntry($registry->entry((string) $this->argument('name')));
        } catch (RuntimeException|InvalidRegistry $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
