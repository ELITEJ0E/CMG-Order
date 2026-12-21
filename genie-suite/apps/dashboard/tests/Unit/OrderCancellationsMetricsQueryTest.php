<?php

use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Operations\OperationsKpis;
use App\Services\Sales\OrderCancellationsMetricsQuery;
use App\Services\Sales\SalesMetricsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('summary rates are order counts over orders placed and add up to 100%', function () {
    $tenant = Tenant::factory()->create();

    seedMonthlySalesRows($tenant->id, [
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'total_orders' => 8,
            'net_sales' => 800,
        ],
    ]);

    seedDailyOrderCancellationsRows($tenant->id, [
        [
            'business_date' => '2026-05-10',
            'outlet_id' => 'outlet-a',
            'order_status' => 'voided',
            'cancel_refund_amount' => 50,
            'cancel_refund_orders' => 2,
        ],
        [
            'business_date' => '2026-05-12',
            'outlet_id' => 'outlet-a',
            'order_status' => 'refunded',
            'cancel_refund_amount' => 30,
            'cancel_refund_orders' => 1,
        ],
    ]);

    $filters = may2026DashboardFilters($tenant->id);
    $completedOrders = app(SalesMetricsQuery::class)->summary($filters)->orders;
    $summary = app(OrderCancellationsMetricsQuery::class)->summary($filters, $completedOrders);

    expect($summary['amount'])->toBe(80.0)
        ->and($summary['orders'])->toBe(3)
        ->and($summary['voidedAndCancelledOrders'])->toBe(2)
        ->and($summary['refundedOrders'])->toBe(1)
        ->and($summary['cancellationRatePct'])->toBe(2 / 11 * 100)
        ->and($summary['refundRatePct'])->toBe(1 / 11 * 100)
        ->and($summary['fulfilmentRatePct'])->toBe(8 / 11 * 100)
        ->and($summary['cancellationRatePct'] + $summary['refundRatePct'] + $summary['fulfilmentRatePct'])
        ->toEqualWithDelta(100.0, 1e-9)
        ->and($summary['trends']['amount']['previousValue'])->toBe(0.0);
});

test('summary includes percentage-point rate trends for the compare period', function () {
    $tenant = Tenant::factory()->create();

    seedMonthlySalesRows($tenant->id, [
        [
            'month' => '2026-04-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'total_orders' => 9,
            'net_sales' => 900,
        ],
        [
            'month' => '2026-05-01',
            'outlet_id' => 'outlet-a',
            'outlet_name' => 'Outlet A',
            'total_orders' => 8,
            'net_sales' => 800,
        ],
    ]);

    seedDailyOrderCancellationsRows($tenant->id, [
        [
            'business_date' => '2026-04-10',
            'outlet_id' => 'outlet-a',
            'order_status' => 'voided',
            'cancel_refund_amount' => 40,
            'cancel_refund_orders' => 1,
        ],
        [
            'business_date' => '2026-05-10',
            'outlet_id' => 'outlet-a',
            'order_status' => 'voided',
            'cancel_refund_amount' => 50,
            'cancel_refund_orders' => 1,
        ],
        [
            'business_date' => '2026-05-12',
            'outlet_id' => 'outlet-a',
            'order_status' => 'refunded',
            'cancel_refund_amount' => 30,
            'cancel_refund_orders' => 1,
        ],
    ]);

    $filters = may2026DashboardFilters($tenant->id);
    $salesSummary = app(SalesMetricsQuery::class)->summary($filters);
    $previousCompletedOrders = (int) ($salesSummary->trends['orders']['previousValue'] ?? 0);
    $summary = app(OrderCancellationsMetricsQuery::class)->summary(
        $filters,
        $salesSummary->orders,
        $previousCompletedOrders,
    );

    expect($previousCompletedOrders)->toBe(9)
        ->and($summary['cancellationRatePct'])->toBe(10.0)
        ->and($summary['refundRatePct'])->toBe(10.0)
        ->and($summary['fulfilmentRatePct'])->toBe(80.0)
        ->and($summary['trends']['cancellationRatePct']['previousValue'])->toBe(10.0)
        ->and($summary['trends']['refundRatePct']['previousValue'])->toBe(0.0)
        ->and($summary['trends']['fulfilmentRatePct']['previousValue'])->toBe(90.0)
        ->and($summary['trends']['cancellationRatePct']['contextKind'])->toBe('percentage-point');
});

test('summary returns zero rates when there are no orders', function () {
    // A warehouse query always has a Tenant (TenantNotPlaced): one with no orders.
    $tenant = Tenant::factory()->create();

    $summary = app(OrderCancellationsMetricsQuery::class)->summary(may2026DashboardFilters($tenant->id), 0);

    expect($summary['amount'])->toBe(0.0)
        ->and($summary['orders'])->toBe(0)
        ->and($summary['cancellationRatePct'])->toBe(0.0)
        ->and($summary['refundRatePct'])->toBe(0.0)
        ->and($summary['fulfilmentRatePct'])->toBe(0.0)
        ->and($summary['trends']['amount']['previousValue'])->toBe(0.0);
});

test('dailySummary returns cancel refund amount and order-count rates keyed by day of month', function () {
    $tenant = Tenant::factory()->create();

    seedDailyOrderCancellationsRows($tenant->id, [
        [
            'business_date' => '2026-05-10',
            'outlet_id' => 'outlet-a',
            'order_status' => 'voided',
            'cancel_refund_amount' => 50,
            'cancel_refund_orders' => 1,
        ],
        [
            'business_date' => '2026-05-12',
            'outlet_id' => 'outlet-a',
            'order_status' => 'refunded',
            'cancel_refund_amount' => 30,
            'cancel_refund_orders' => 1,
        ],
    ]);

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 900, 'total_orders' => 9],
        ['business_date' => '2026-05-12', 'outlet_id' => 'outlet-a', 'net_sales' => 300, 'total_orders' => 3],
    ]);

    $series = app(OrderCancellationsMetricsQuery::class)->dailySummary(
        may2026DashboardFilters($tenant->id),
    );

    expect($series['amount']['10'])->toBe(50.0)
        ->and($series['amount']['12'])->toBe(30.0)
        ->and($series['amount']['11'])->toBe(0.0)
        ->and($series['voidedAndCancelledOrders']['10'])->toBe(1)
        ->and($series['refundedOrders']['12'])->toBe(1)
        ->and($series['cancellationRatePct']['10'])->toBe(10.0)
        ->and($series['fulfilmentRatePct']['10'])->toBe(90.0)
        ->and($series['refundRatePct']['12'])->toBe(25.0)
        ->and($series['fulfilmentRatePct']['12'])->toBe(75.0)
        ->and($series['fulfilmentRatePct']['11'])->toBe(0.0);
});

test('dailySummary pads rate sparklines to sales days when there are no cancellations', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
        ['business_date' => '2026-05-03', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
    ]);

    $series = app(OrderCancellationsMetricsQuery::class)->dailySummary(
        may2026DashboardFilters($tenant->id),
    );

    expect($series['amount'])->toBe([])
        ->and($series['cancellationRatePct'])->toBe(['1' => 0.0, '2' => 0.0, '3' => 0.0])
        ->and($series['refundRatePct'])->toBe(['1' => 0.0, '2' => 0.0, '3' => 0.0])
        ->and($series['fulfilmentRatePct'])->toBe(['1' => 100.0, '2' => 0.0, '3' => 100.0]);
});

test('dailySummary extends rate sparklines to the last sales day after the last cancel', function () {
    $tenant = Tenant::factory()->create();

    seedDailyOrderCancellationsRows($tenant->id, [
        [
            'business_date' => '2026-05-10',
            'outlet_id' => 'outlet-a',
            'order_status' => 'voided',
            'cancel_refund_amount' => 50,
            'cancel_refund_orders' => 1,
        ],
    ]);

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
        ['business_date' => '2026-05-15', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
    ]);

    $series = app(OrderCancellationsMetricsQuery::class)->dailySummary(
        may2026DashboardFilters($tenant->id),
    );

    expect($series['cancellationRatePct']['10'])->toBe(20.0)
        ->and($series['cancellationRatePct']['15'])->toBe(0.0)
        ->and($series['refundRatePct']['10'])->toBe(0.0)
        ->and($series['refundRatePct']['15'])->toBe(0.0)
        ->and($series['amount'])->not->toHaveKey('15');
});

test('dailySummary aligns rates by date in the weekly view when cancellations skip days', function () {
    $tenant = Tenant::factory()->create();

    seedDailyOrderCancellationsRows($tenant->id, [
        [
            'business_date' => '2026-05-13',
            'outlet_id' => 'outlet-a',
            'order_status' => 'cancelled',
            'cancel_refund_amount' => 20,
            'cancel_refund_orders' => 1,
        ],
    ]);

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-11', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
        ['business_date' => '2026-05-12', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
        ['business_date' => '2026-05-13', 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 4],
    ]);

    $series = app(OrderCancellationsMetricsQuery::class)->dailySummary(new DashboardFilters(
        period: 'weekly',
        startDate: '2026-05-11',
        endDate: '2026-05-17',
        tenantId: $tenant->id,
    ));

    expect($series['amount'])->toBe([20.0])
        ->and($series['cancellationRatePct'])->toBe([0.0, 0.0, 20.0])
        ->and($series['fulfilmentRatePct'])->toBe([100.0, 100.0, 80.0]);
});

test('the operations rates take a channel filter on both sides', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'net_sales' => 900, 'gross_sales' => 900, 'total_orders' => 90],
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'net_sales' => 90, 'gross_sales' => 90, 'total_orders' => 9],
    ]);
    seedDailyOrderCancellationsRows($tenant->id, [
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'store', 'order_status' => 'cancelled', 'cancel_refund_amount' => 90, 'cancel_refund_orders' => 9],
        ['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'channel' => 'grabfood', 'order_status' => 'cancelled', 'cancel_refund_amount' => 10, 'cancel_refund_orders' => 1],
    ]);

    $grabFood = new DashboardFilters(
        channels: ['grabfood'],
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        tenantId: $tenant->id,
    );

    // GrabFood alone: 1 cancelled of 10 placed, not every channel's 10 of 19.
    expect(app(OperationsKpis::class)->for($grabFood)['cancellationRate']->value)->toBe(10.0);
});
