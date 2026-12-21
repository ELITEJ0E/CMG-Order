<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026 against April. Outlet A preps three lunch orders in 800 seconds
 * (two on Monday 4 May in 600, one on Tuesday in 200), against two in 400 in
 * April; Outlet B one Monday dinner in 120. A completes nine orders in store
 * and loses one to a cancellation; B completes one on GrabFood.
 */
function operationsMeasurePage(string $measure): TestResponse
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    seedHourlyOrderLifecycleRows($tenant->id, [
        ['business_date' => '2026-04-30', 'hour' => 12, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'prep_seconds_sum' => 400, 'prep_order_count' => 2],
        ['business_date' => '2026-05-04', 'hour' => 12, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'prep_seconds_sum' => 600, 'prep_order_count' => 2],
        ['business_date' => '2026-05-05', 'hour' => 12, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'prep_seconds_sum' => 200, 'prep_order_count' => 1],
        ['business_date' => '2026-05-04', 'hour' => 19, 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'prep_seconds_sum' => 120, 'prep_order_count' => 1],
    ]);
    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-04', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'total_orders' => 9, 'net_sales' => 900],
        ['business_date' => '2026-05-04', 'outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'channel' => 'grabfood', 'total_orders' => 1, 'net_sales' => 100],
    ]);
    seedDailyOrderCancellationsRows($tenant->id, [
        ['business_date' => '2026-05-04', 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'order_status' => 'cancelled', 'cancel_refund_amount' => 50],
    ]);

    return test()->actingAs($user)->get(route('operations.measure', ['measure' => $measure, ...may2026PeriodQueryParams()]));
}

test('a time page carries the time by hour and by weekday and hour, and its breakdown slowest first', function () {
    operationsMeasurePage('prep-time')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Operations/MeasureView')
            ->where('measure', 'prepTime')
            ->where('metric.value', fn ($seconds) => abs($seconds - 920 / 4) < 0.001)
            ->has('hours.byHour', 2)
            ->where('hours.byHour.0.hour', 12)
            ->where('hours.byHour.0.weekday', null)
            ->where('hours.byHour.0.orders', 3)
            ->where('hours.byHour.0.value', fn ($seconds) => abs($seconds - 800 / 3) < 0.001)
            ->has('hours.byWeekdayHour', 3)
            ->where('hours.byWeekdayHour.0', ['weekday' => 1, 'hour' => 12, 'value' => 300, 'orders' => 2])
            ->where('hours.byWeekdayHour.2', ['weekday' => 2, 'hour' => 12, 'value' => 200, 'orders' => 1])
            ->has('breakdowns', fn (Assert $breakdowns) => $breakdowns
                ->hasAll(['outlets', 'channels', 'order-types']))
            ->where('breakdowns.outlets.0.name', 'Outlet A')
            ->where('breakdowns.outlets.0.previous', 200)
            ->where('breakdowns.outlets.0.sharePct', 75)
            ->where('breakdowns.outlets.1.value', 120)
            ->where('breakdowns.outlets.1.sharePct', 25));
});

test('a rate page has no hours, and its breakdown puts the lowest fulfillment first', function () {
    operationsMeasurePage('fulfillment-rate')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('measure', 'fulfillmentRate')
            ->where('hours', null)
            ->has('breakdowns', fn (Assert $breakdowns) => $breakdowns
                ->hasAll(['outlets', 'channels', 'order-types']))
            ->where('breakdowns.outlets.0.name', 'Outlet A')
            ->where('breakdowns.outlets.0.value', 90)
            ->where('breakdowns.outlets.0.sharePct', fn ($share) => abs($share - 100 * 10 / 11) < 0.001)
            ->where('breakdowns.outlets.1.value', 100));
});

test('the cancellation rate counts cancelled orders over orders placed, highest first', function () {
    operationsMeasurePage('cancellation-rate')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('breakdowns.outlets.0.name', 'Outlet A')
            ->where('breakdowns.outlets.0.value', 10)
            ->where('breakdowns.outlets.1.value', 0));
});

test('a rate page breaks the rate down by channel, as hi-fi v1.2 tabs it', function () {
    operationsMeasurePage('cancellation-rate')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->has('breakdowns.channels', 2)
            ->where('breakdowns.channels.0.name', 'In-store')
            ->where('breakdowns.channels.0.value', 10)
            ->where('breakdowns.channels.1.name', 'GrabFood')
            ->where('breakdowns.channels.1.value', 0));
});
