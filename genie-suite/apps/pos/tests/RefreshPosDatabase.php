<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * RefreshDatabase, with the database given its schema first (ADR-038): migrated fresh once, and each test run in a
 * transaction.
 */
trait RefreshPosDatabase
{
    use RefreshDatabase;

    protected function migrateDatabases(): void
    {
        // A worker's copy is a new database, and the migrations need its schema.
        $this->artisan('schemas:prepare');
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
    }
}
