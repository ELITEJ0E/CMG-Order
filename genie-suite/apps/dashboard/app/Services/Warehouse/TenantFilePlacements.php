<?php

namespace App\Services\Warehouse;

use Devium\Toml\Toml;
use RuntimeException;

/**
 * Each Tenant's warehouse from its file, data-pipeline/tenants/<slug>.toml (`[tenant]` with `tenant_id` and
 * `warehouse`): the files the data pipeline loads and builds each Tenant by, so the Dashboard reads a Tenant's marts
 * where the pipeline put them. The image carries the folder (Dockerfile); dev and tests read it in the checkout
 * (config `database.tenant_files`, TENANT_FILES_PATH).
 *
 * The files change only with a deploy, which restarts every Dashboard process, so they are read once per process
 * (bound as a singleton). A file that is not valid TOML, or lacks either key, fails loudly; the pipeline's runner
 * checks the rest of each file (data-pipeline/ingestion/tenant_config.py).
 */
final class TenantFilePlacements implements Placements
{
    /** @var array<int, string>|null The warehouse by Tenant ID, once read. */
    private ?array $warehouses = null;

    public function __construct(private readonly string $directory) {}

    public function warehouseOf(int $tenantId): ?string
    {
        return ($this->warehouses ??= $this->read())[$tenantId] ?? null;
    }

    /** @return array<int, string> */
    private function read(): array
    {
        if (! is_dir($this->directory)) {
            throw new RuntimeException("No Tenants' files at {$this->directory} (TENANT_FILES_PATH): the data pipeline's tenants/ folder.");
        }

        $warehouses = [];
        $files = glob($this->directory.'/*.toml') ?: [];
        sort($files);
        foreach ($files as $file) {
            $tenant = Toml::decode((string) file_get_contents($file), asArray: true)['tenant'] ?? null;
            $tenantId = is_array($tenant) ? ($tenant['tenant_id'] ?? null) : null;
            $warehouse = is_array($tenant) ? ($tenant['warehouse'] ?? null) : null;
            if (! is_int($tenantId) || ! is_string($warehouse) || $warehouse === '') {
                throw new RuntimeException("{$file} needs [tenant] with tenant_id (a number) and warehouse (a name).");
            }
            if (isset($warehouses[$tenantId])) {
                throw new RuntimeException("Tenant {$tenantId} has two files in {$this->directory}; {$file} is the second.");
            }
            $warehouses[$tenantId] = $warehouse;
        }

        return $warehouses;
    }
}
