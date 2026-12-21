<?php

use App\Models\Marts\DailyMenuPerformance;

/**
 * The scan-count tests' Tenant: a little of every mart the standard pages
 * read, so each service runs its whole path rather than stopping at an empty
 * read. The figures don't matter, only that every query runs.
 *
 * Two outlets in two regions, A long open and B opened in March 2026 (a new
 * outlet), trading on days in May 2026, April 2026 and May 2025, with hourly
 * rows for 1 June (the travelled-to today), menu rows, payment methods,
 * cancellations, order times, and the Members and Rewards marts.
 */
function seedScanCountFixture(int $tenantId): void
{
    seedDimOutlets($tenantId, [
        ['source_outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A', 'region_name' => 'Central', 'start_operation_date' => '2024-01-01'],
        ['source_outlet_id' => 'outlet-b', 'outlet_name' => 'Outlet B', 'region_name' => 'North', 'start_operation_date' => '2026-03-01'],
    ]);

    $days = ['2025-05-12', '2026-04-10', '2026-04-30', '2026-05-04', '2026-05-10', '2026-05-31'];
    $sales = [];
    $payments = [];
    $cancellations = [];
    $lifecycle = [];
    $menu = [];

    foreach ($days as $day) {
        foreach (['outlet-a', 'outlet-b'] as $outlet) {
            if ($outlet === 'outlet-b' && $day < '2026-03-01') {
                continue;
            }

            $sales[] = ['business_date' => $day, 'outlet_id' => $outlet, 'channel' => 'store', 'order_type' => 'dinein', 'total_orders' => 4, 'net_sales' => 400];
            $sales[] = ['business_date' => $day, 'outlet_id' => $outlet, 'channel' => 'grabfood', 'order_type' => 'delivery', 'total_orders' => 2, 'net_sales' => 180];
            $payments[] = ['business_date' => $day, 'outlet_id' => $outlet, 'payment_method' => 'cash', 'total_orders' => 3, 'net_sales' => 300];
            $payments[] = ['business_date' => $day, 'outlet_id' => $outlet, 'payment_method' => 'card', 'total_orders' => 3, 'net_sales' => 280];
            $cancellations[] = ['business_date' => $day, 'outlet_id' => $outlet, 'order_status' => 'cancelled', 'cancel_refund_amount' => 20];
            $lifecycle[] = ['business_date' => $day, 'hour' => 12, 'outlet_id' => $outlet, 'prep_seconds_sum' => 600, 'prep_order_count' => 2];

            foreach ([['Burger', 'Burgers', 30, 360, 150], ['Fries', 'Sides', 20, 80, 20]] as [$item, $category, $units, $amount, $profit]) {
                $menu[] = [
                    'business_date' => $day,
                    'tenant_id' => $tenantId,
                    'outlet_id' => $outlet,
                    'outlet_name' => $outlet,
                    'product_id' => strtolower($item),
                    'product_name' => $item,
                    'category_name' => $category,
                    'quantity' => $units,
                    'gross_amount' => $amount,
                    'ideal_food_cost' => $amount - $profit,
                    'gross_profit' => $profit,
                    'gross_margin_pct' => 0,
                    'refreshed_at' => now(),
                ];
            }
        }
    }

    seedDailySalesRows($tenantId, $sales);
    seedMonthlySalesRows($tenantId, array_map(fn (array $row) => [
        ...array_diff_key($row, ['business_date' => true]),
        'month' => substr($row['business_date'], 0, 7).'-01',
    ], $sales));
    seedDailySalesByPaymentMethodRows($tenantId, $payments);
    seedMonthlySalesByPaymentMethodRows($tenantId, array_map(fn (array $row) => [
        ...array_diff_key($row, ['business_date' => true]),
        'month' => substr($row['business_date'], 0, 7).'-01',
    ], $payments));
    seedDailyOrderCancellationsRows($tenantId, $cancellations);
    seedHourlyOrderLifecycleRows($tenantId, $lifecycle);

    DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert($menu);
    seedMonthlyMenuRows($tenantId, array_map(fn (array $daily) => [
        ...array_diff_key($daily, array_flip(['business_date', 'tenant_id', 'refreshed_at'])),
        'month' => substr($daily['business_date'], 0, 7).'-01',
    ], $menu));

    // Today, 1 June 2026, so far: Live Updates and the hourly reads.
    seedHourlySalesRows($tenantId, [
        ['business_date' => '2026-06-01', 'hour' => 9, 'outlet_id' => 'outlet-a', 'net_sales' => 120, 'total_orders' => 2],
        ['business_date' => '2026-05-25', 'hour' => 9, 'outlet_id' => 'outlet-a', 'net_sales' => 100, 'total_orders' => 2],
    ]);

    seedDailyMemberStagesRows($tenantId, [
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'stage' => 'active', 'members' => 4, 'usual_monthly_spend' => 0],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'stage' => 'active', 'members' => 3, 'usual_monthly_spend' => 0],
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-b', 'stage' => 'at_risk', 'members' => 2, 'usual_monthly_spend' => 300],
    ]);
    seedDailyNewMembersRows($tenantId, [
        ['business_date' => '2026-05-04', 'outlet_id' => 'outlet-a', 'new_members' => 2],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'new_members' => 1],
    ]);
    seedDailyMemberRetentionRows($tenantId, [
        ['business_date' => '2026-05-31', 'outlet_id' => 'outlet-a', 'members_year_ago' => 4, 'still_active' => 3],
        ['business_date' => '2026-04-30', 'outlet_id' => 'outlet-a', 'members_year_ago' => 2, 'still_active' => 2],
    ]);
    seedDailySalesByCustomerSegmentRows($tenantId, [
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-a', 'segment' => 'member', 'total_orders' => 3, 'net_sales' => 60],
        ['business_date' => '2026-05-06', 'outlet_id' => 'outlet-a', 'segment' => 'guest', 'total_orders' => 4, 'net_sales' => 40],
        ['business_date' => '2026-04-10', 'outlet_id' => 'outlet-a', 'segment' => 'member', 'total_orders' => 3, 'net_sales' => 30],
    ]);
    seedDailyMemberOrdersRows($tenantId, [
        ['business_date' => '2026-05-06', 'member_key' => 'm1', 'outlet_id' => 'outlet-a', 'tier' => 'GOLD', 'orders' => 3, 'net_sales' => 60, 'points_redeemed' => 300],
        ['business_date' => '2026-04-10', 'member_key' => 'm1', 'outlet_id' => 'outlet-a', 'tier' => 'GOLD', 'orders' => 3, 'net_sales' => 30, 'points_redeemed' => 30],
    ]);
    seedDailyPointsOutstandingRows($tenantId, [
        ['business_date' => '2026-04-30', 'tier' => 'GOLD', 'members' => 2, 'points_outstanding' => 5000],
        ['business_date' => '2026-05-31', 'tier' => 'GOLD', 'members' => 2, 'points_outstanding' => 8000],
    ]);
    seedDimHhLoyaltyTiers($tenantId, [
        ['tier_name' => 'SILVER', 'tier_rank' => 1],
        ['tier_name' => 'GOLD', 'tier_rank' => 2],
    ]);
}
