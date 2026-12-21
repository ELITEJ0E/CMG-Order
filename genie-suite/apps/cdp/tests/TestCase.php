<?php

namespace Tests;

use Genie\Testing\ParallelDatabases;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        ParallelDatabases::register($app);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Pages render without a Vite build or dev server.
        $this->withoutVite();
    }
}
