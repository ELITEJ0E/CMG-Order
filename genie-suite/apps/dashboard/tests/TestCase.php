<?php

namespace Tests;

use App\Models\Tenant;
use App\Services\Warehouse\Placements;
use Genie\Testing\ParallelDatabases;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Once;
use Tests\Support\TestPlacements;

abstract class TestCase extends BaseTestCase
{
    private static bool $pipelineMigrated = false;

    /**
     * Each request starts without the `once()` results of the one before,
     * as in production: a test's requests share one app, and the shared
     * services memoize per request (bound scoped), so a test that changes
     * the data between two requests would otherwise get the first figures
     * back. Scoped instances are kept, so a mocked service stays mocked.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Once::flush();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    public function createApplication()
    {
        $app = parent::createApplication();
        ParallelDatabases::register($app);

        return $app;
    }

    /**
     * The test warehouse is the test database itself (phpunit.xml names it for both; under --parallel, ParallelDatabases
     * moves both to the worker's copy). It holds the pipeline's run queue, schema `pipeline`, migrated by the runner's
     * migrations: every page reads the Sync state from it. Each test starts with it empty.
     */
    protected function setUpTraits()
    {
        if (! self::$pipelineMigrated) {
            migratePipelineSchema();
            self::createEveryMartTable();
            self::$pipelineMigrated = true;
        }
        pipelineConnection()->table('pipeline.runs')->delete();

        // Placements a test sets, in place of the Tenants' files.
        $this->app->instance(Placements::class, new TestPlacements);

        $traits = parent::setUpTraits();

        // Every Tenant a test creates is placed in the test warehouse, as its file would place it: the Dashboard reads a
        // Tenant's marts only from its placement, and fails on a Tenant with none.
        Tenant::created(fn (Tenant $tenant) => placeTenant($tenant->id, replace: false));

        return $traits;
    }

    /**
     * Every table the tests' `ensure…Table(s)()` helpers make (tests/Support/MartRebuild.php), empty, once per process.
     * A page reads marts that only some tests create, so on a new test database (a worktree's, or a parallel worker's)
     * a test that does not create them itself would otherwise fail, and pass only where an earlier run left them.
     */
    private static function createEveryMartTable(): void
    {
        foreach (get_defined_functions()['user'] as $function) {
            $reflection = new \ReflectionFunction($function);

            if (preg_match('/^ensure\w+tables?$/i', $reflection->getName()) && $reflection->getNumberOfParameters() === 0) {
                $reflection->invoke();
            }
        }
    }
}
