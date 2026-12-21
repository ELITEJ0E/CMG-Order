<?php

namespace Genie\Auth\Tests;

use Genie\Auth\GenieAuthServiceProvider;
use Genie\Auth\Testing\FakeKeycloak;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const ISSUER = FakeKeycloak::ISSUER;

    protected string $mode = 'sso';

    protected function getPackageProviders($app): array
    {
        return [GenieAuthServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('app.name', 'Analytical Dashboard');
        $app['config']->set('genie-auth.mode', $this->mode);
        $app['config']->set('genie-auth.issuer', self::ISSUER);
        $app['config']->set('genie-auth.client_id', 'dashboard');
        $app['config']->set('genie-auth.client_secret', 'secret');
        $app['config']->set('genie-auth.product', 'dashboard');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }
}
