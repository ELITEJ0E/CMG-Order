<?php

declare(strict_types=1);

namespace App\Commands;

use Genie\TenantGenerator\Core\Format\InvalidDemoTenant;
use Genie\TenantGenerator\Core\Format\Reader;
use LaravelZero\Framework\Commands\Command;

class VerifyCommand extends Command
{
    protected $signature = 'verify {dir : A Demo Tenant directory}';

    protected $description = 'Check a Demo Tenant: its hashes, row counts, its customers, every order invariant, and expected.json';

    public function handle(): int
    {
        $directory = (string) $this->argument('dir');

        try {
            $reader = Reader::open($directory);
            $reader->verify();
        } catch (InvalidDemoTenant $e) {
            $this->components->error("{$directory} is not a valid Demo Tenant.");
            $this->components->bulletList($e->reasons());

            return self::FAILURE;
        }

        $manifest = $reader->manifest();
        $this->components->info(sprintf(
            '%s is valid: format %s, %s, %s – %s, %d outlets, %d menu items, %d customers, %d orders.',
            $directory,
            $manifest->formatVersion(),
            $manifest->tenantRef(),
            $manifest->periodFrom(),
            $manifest->periodTo(),
            $manifest->rows('outlets'),
            $manifest->rows('menu_items'),
            $manifest->rows('customers'),
            $manifest->rows('orders'),
        ));

        return self::SUCCESS;
    }
}
