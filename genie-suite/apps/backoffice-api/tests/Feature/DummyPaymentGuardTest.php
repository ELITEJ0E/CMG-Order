<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The dummy payment page marks an order paid with no payment seen, so the API
 * refuses to start with it on in production.
 */
class DummyPaymentGuardTest extends TestCase
{
    public function test_the_api_refuses_to_start_in_production_with_the_dummy_payment_on(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['orders.dummy_payment' => true]);

        $this->expectExceptionObject(new RuntimeException('ORDERS_DUMMY_PAYMENT=true is not allowed in production.'));

        (new AppServiceProvider($this->app))->boot();
    }

    public function test_it_starts_in_production_with_the_dummy_payment_off_and_elsewhere_with_it_on(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['orders.dummy_payment' => false]);
        (new AppServiceProvider($this->app))->boot();

        $this->app->detectEnvironment(fn () => 'staging');
        config(['orders.dummy_payment' => true]);
        (new AppServiceProvider($this->app))->boot();

        $this->addToAssertionCount(1);
    }
}
