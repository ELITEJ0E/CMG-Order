<?php

namespace Tests;

use App\Customer\CustomerDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * RefreshDatabase for both of the CDP's databases (ADR-025): each is given its schema (ADR-038) and migrated fresh
 * once, with its own migrations, and each test runs in a transaction on both.
 */
trait RefreshDatabases
{
    use RefreshDatabase;

    protected function migrateDatabases(): void
    {
        // A worker's copies are new databases, and the migrations need each one's schema (ADR-038).
        $this->artisan('schemas:prepare');
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        $this->artisan('schemas:prepare', ['--database' => CustomerDatabase::CONNECTION]);
        $this->artisan('migrate:fresh', [
            ...$this->migrateFreshUsing(),
            '--database' => CustomerDatabase::CONNECTION,
            '--path' => 'database/migrations/customer',
        ]);
    }

    /**
     * @return list<string|null>
     */
    protected function connectionsToTransact(): array
    {
        return [null, CustomerDatabase::CONNECTION];
    }
}
