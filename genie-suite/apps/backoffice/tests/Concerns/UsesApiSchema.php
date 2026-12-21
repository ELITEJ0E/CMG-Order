<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * A fresh in-memory database built from the API's migrations: the API owns the
 * schema (docs/changelog/0005-single-migration-owner.md), and the portal reads
 * and writes its tables. Pages render without the Vite build.
 */
trait UsesApiSchema
{
    use RefreshDatabase {
        migrateFreshUsing as private refreshDatabaseMigrateFreshUsing;
    }

    protected function migrateFreshUsing(): array
    {
        return $this->refreshDatabaseMigrateFreshUsing() + [
            '--path' => realpath(base_path('../api/database/migrations')),
            '--realpath' => true,
        ];
    }

    protected function setUpUsesApiSchema(): void
    {
        $this->withoutVite();
    }
}
