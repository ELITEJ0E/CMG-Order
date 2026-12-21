<?php

use App\Models\Tenant;
use App\Services\Operations\OperationsKpis;
use App\Services\Operations\OutletOperationsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * May 2026: Outlet A trades all month and reports on two days, with one order
 * cancelled and one refunded; Outlet B opens on the 20th and reports once, on
 * the 25th, the latest day anyone reported.
 */
function seedOutletOperationsFixture(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'start_operation_date' => '2026-05-20'],
    ]);

    seedDailySalesRows($tenantId, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'total_orders' => 8, 'net_sales' => 800],
        ['business_date' => '2026-05-11', 'outlet_id' => 'outlet-a', 'total_orders' => 2, 'net_sales' => 200],
        ['business_date' => '2026-05-25', 'outlet_id' => 'outlet-b', 'total_orders' => 5, 'net_sales' => 500],
    ]);

    seedHourlyOrderLifecycleRows($tenantId, [
        ['business_date' => '2026-05-10', 'hour' => 12, 'outlet_id' => 'outlet-a', 'prep_seconds_sum' => 600, 'prep_order_count' => 2, 'delivery_seconds_sum' => 1800, 'delivery_order_count' => 1],
        ['business_date' => '2026-05-25', 'hour' => 12, 'outlet_id' => 'outlet-b', 'prep_seconds_sum' => 900, 'prep_order_count' => 1],
    ]);

    seedDailyOrderCancellationsRows($tenantId, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'order_status' => 'cancelled', 'cancel_refund_amount' => 20],
        ['business_date' => '2026-05-11', 'outlet_id' => 'outlet-a', 'order_status' => 'refunded', 'cancel_refund_amount' => 30],
    ]);
}

test('outlet operations lists every outlet with its times, rates and missing days', function () {
    $tenant = Tenant::factory()->create();
    seedOutletOperationsFixture($tenant->id);

    [$a, $b] = app(OutletOperationsQuery::class)->byOutlet(may2026DashboardFilters($tenant->id));

    expect($a->id)->toBe('outlet-a')
        ->and($a->name)->toBe('Outlet A')
        ->and($a->region)->toBe('Central')
        ->and($a->orders)->toBe(10)
        ->and($a->placedOrders)->toBe(12)
        ->and($a->prepTime)->toBe(300.0)
        ->and($a->serveTime)->toBeNull()
        ->and($a->deliveryTime)->toBe(1800.0)
        ->and($a->fulfillmentRate)->toEqualWithDelta(83.333, 0.001)
        ->and($a->cancellationRate)->toEqualWithDelta(8.333, 0.001)
        ->and($a->refundRate)->toEqualWithDelta(8.333, 0.001)
        // May 1–25 (the latest day anyone reported), less the two it reported.
        ->and($a->daysNotReported)->toBe(23)
        ->and($b->id)->toBe('outlet-b')
        ->and($b->fulfillmentRate)->toBe(100.0)
        ->and($b->cancellationRate)->toBe(0.0)
        // Open May 20–25, reported once.
        ->and($b->daysNotReported)->toBe(5);
});

test('outlet operations is empty when no mart has a row in scope', function () {
    $tenant = Tenant::factory()->create();
    seedOutletOperationsFixture($tenant->id);

    $filters = may2026DashboardFilters($tenant->id)->withPinnedOutlet('outlet-z');

    expect(app(OutletOperationsQuery::class)->byOutlet($filters))->toBe([]);
});

test('operations kpis total the scope and name the outlet behind each figure', function () {
    $tenant = Tenant::factory()->create();
    seedOutletOperationsFixture($tenant->id);

    $filters = may2026DashboardFilters($tenant->id);
    $metrics = app(OperationsKpis::class)->for($filters, app(OutletOperationsQuery::class)->byOutlet($filters));

    expect(array_keys($metrics))->toBe(['prepTime', 'serveTime', 'deliveryTime', 'fulfillmentRate', 'cancellationRate', 'refundRate'])
        // 1,500 seconds over three orders, and B is the slower.
        ->and($metrics['prepTime']->value)->toBe(500.0)
        ->and($metrics['prepTime']->context)->toBe('Outlet B')
        ->and($metrics['serveTime']->value)->toBeNull()
        // Only one outlet delivers, so none is named.
        ->and($metrics['deliveryTime']->value)->toBe(1800.0)
        ->and($metrics['deliveryTime']->context)->toBeNull()
        // 15 completed of 17 placed.
        ->and($metrics['fulfillmentRate']->value)->toEqualWithDelta(88.235, 0.001)
        ->and($metrics['fulfillmentRate']->context)->toBe('Outlet A')
        ->and($metrics['cancellationRate']->value)->toEqualWithDelta(5.882, 0.001)
        ->and($metrics['cancellationRate']->context)->toBe('Outlet A')
        ->and($metrics['refundRate']->value)->toEqualWithDelta(5.882, 0.001)
        // The rates add up: fulfilled, cancelled and refunded orders are all the orders placed.
        ->and($metrics['fulfillmentRate']->value + $metrics['cancellationRate']->value + $metrics['refundRate']->value)->toEqualWithDelta(100.0, 0.0001);
});
