<?php

namespace Tests;

use App\Catalog\ItemImages;
use App\Devices\CurrentDevice;
use App\Tenancy\CurrentTenant;
use Genie\Testing\ParallelDatabases;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /** This test's own folder for the item photos' disk. */
    private ?string $catalogImages = null;

    public function createApplication()
    {
        $app = parent::createApplication();
        ParallelDatabases::register($app);

        return $app;
    }

    /**
     * No test reaches the network: a request no fake answers fails the test rather than reaching a live Keycloak,
     * CDP or MyInvois (each test fakes what it calls: fakeBackOffice(), fakeCdp(), fakeMyInvois()). No test writes item
     * photos into storage/app either: each has its own empty folder for the disk, kept with its config (served, with
     * its URL), which Storage::fake() would drop.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->catalogImages = sys_get_temp_dir().'/pos-catalog-images-'.bin2hex(random_bytes(8));
        config(['filesystems.disks.'.ItemImages::DISK.'.root' => $this->catalogImages]);
        Storage::forgetDisk(ItemImages::DISK);
    }

    protected function tearDown(): void
    {
        if ($this->catalogImages !== null) {
            File::deleteDirectory($this->catalogImages);
        }

        parent::tearDown();
    }

    /**
     * Each request starts with no scoped instances, as it does in its own process (or under Octane), so nothing a
     * request signed in (the Tenant, the device) leaks into the next one. After it, the test's own code runs with no
     * Tenant or device, as a command or job would; Context is kept, for asserting on.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $this->app->forgetInstance(CurrentTenant::class);
            $this->app->forgetInstance(CurrentDevice::class);
        }
    }
}
