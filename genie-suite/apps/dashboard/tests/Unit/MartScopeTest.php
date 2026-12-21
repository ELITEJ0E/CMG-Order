<?php

use App\Models\Marts\DailyCampaignPerformanceByOutlet;
use App\Models\Marts\DailyFoodCostByOutlet;
use App\Models\Marts\DailyMenuPerformance;
use App\Models\Marts\MonthlyActiveMembers;
use App\Models\Marts\MonthlyCampaignPerformanceByOutlet;
use App\Models\Marts\MonthlyFoodCostByOutlet;
use App\Models\Tenant;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Grain;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartScope;
use App\Services\Warehouse\TenantNotPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

/**
 * Seeds one row per tenant for every mart in the catalog. The isolation
 * query uses an open date window so it does not couple to dashboard landing
 * dates. Each mart gets its own seed shape because the tables genuinely have
 * different columns — see app/Services/Dashboard/Mart/Mart.php.
 */
function seedOneRowPerTenant(Mart $mart, int $tenantA, int $tenantB): void
{
    switch ($mart) {
        case Mart::DailySales:
            seedDailySalesRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedDailySalesRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::MonthlySales:
            seedMonthlySalesRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedMonthlySalesRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::HourlySales:
            seedHourlySalesRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedHourlySalesRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::HourlyOrderLifecycle:
            seedHourlyOrderLifecycleRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'prep_order_count' => 1]]);
            seedHourlyOrderLifecycleRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'prep_order_count' => 1]]);
            break;

        case Mart::DailySalesByPaymentMethod:
            seedDailySalesByPaymentMethodRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedDailySalesByPaymentMethodRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::MonthlySalesByPaymentMethod:
            seedMonthlySalesByPaymentMethodRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedMonthlySalesByPaymentMethodRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::DailySalesByCustomerSegment:
            seedDailySalesByCustomerSegmentRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedDailySalesByCustomerSegmentRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::MonthlySalesByCustomerSegment:
            seedMonthlySalesByCustomerSegmentRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedMonthlySalesByCustomerSegmentRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::DailyMenu:
            foreach ([$tenantA, $tenantB] as $tenantId) {
                DailyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert([
                    'business_date' => '2026-05-10', 'tenant_id' => $tenantId, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
                    'product_id' => 'product-a', 'product_name' => 'Item', 'category_name' => 'Cat',
                    'quantity' => 1, 'gross_amount' => 1, 'ideal_food_cost' => 0, 'gross_profit' => 1, 'gross_margin_pct' => 100,
                    'ideal_cost_complete' => true, 'refreshed_at' => now(),
                ]);
            }
            break;

        case Mart::MonthlyMenu:
            seedMonthlyMenuRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'product_name' => 'Item', 'category_name' => 'Cat']]);
            seedMonthlyMenuRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'product_name' => 'Item', 'category_name' => 'Cat']]);
            break;

        case Mart::HourlyMenu:
            seedHourlyMenuRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'gross_amount' => 1]]);
            seedHourlyMenuRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 10, 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'gross_amount' => 1]]);
            break;

        case Mart::DailyMenuSubCategory:
            seedDailyMenuSubCategoryRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'gross_amount' => 1]]);
            seedDailyMenuSubCategoryRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'gross_amount' => 1]]);
            break;

        case Mart::MonthlyMenuSubCategory:
            seedMonthlyMenuSubCategoryRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'gross_amount' => 1]]);
            seedMonthlyMenuSubCategoryRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'gross_amount' => 1]]);
            break;

        case Mart::DailyNewItemPerformance:
            seedDailyNewItemPerformanceRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'gross_amount' => 1]]);
            seedDailyNewItemPerformanceRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'gross_amount' => 1]]);
            break;

        case Mart::MonthlyNewItemPerformance:
            seedMonthlyNewItemPerformanceRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'gross_amount' => 1]]);
            seedMonthlyNewItemPerformanceRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a', 'product_id' => 'p', 'gross_amount' => 1]]);
            break;

        case Mart::DailyFoodCost:
            foreach ([$tenantA, $tenantB] as $tenantId) {
                DailyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
                    'business_date' => '2026-05-10', 'tenant_id' => $tenantId, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
                    'food_cost' => 1, 'ideal_food_cost' => 1, 'refreshed_at' => now(),
                ]);
            }
            break;

        case Mart::MonthlyFoodCost:
            foreach ([$tenantA, $tenantB] as $tenantId) {
                MonthlyFoodCostByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
                    'month' => '2026-05-01', 'tenant_id' => $tenantId, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
                    'food_cost' => 1, 'ideal_food_cost' => 1, 'refreshed_at' => now(),
                ]);
            }
            break;

        case Mart::DailyCampaign:
            foreach ([$tenantA, $tenantB] as $tenantId) {
                DailyCampaignPerformanceByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
                    'business_date' => '2026-05-10', 'tenant_id' => $tenantId, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
                    'channel' => 'dine-in', 'order_type' => 'regular', 'coupon_name' => null,
                    'gross_sales' => 1, 'amount_collected' => 1, 'total_orders' => 1, 'net_sales' => 1, 'avg_order_value' => 1,
                    'total_discounts' => 0, 'total_coupon_amount' => 0, 'service_charge_amount' => 0, 'tax_amount' => 0, 'refreshed_at' => now(),
                ]);
            }
            break;

        case Mart::MonthlyCampaign:
            foreach ([$tenantA, $tenantB] as $tenantId) {
                MonthlyCampaignPerformanceByOutlet::inWarehouse(TEST_WAREHOUSE)->insert([
                    'month' => '2026-05-01', 'tenant_id' => $tenantId, 'outlet_id' => 'outlet-a', 'outlet_name' => 'Outlet A',
                    'channel' => 'dine-in', 'order_type' => 'regular', 'coupon_name' => null,
                    'gross_sales' => 1, 'amount_collected' => 1, 'total_orders' => 1, 'net_sales' => 1, 'avg_order_value' => 1,
                    'total_discounts' => 0, 'total_coupon_amount' => 0, 'service_charge_amount' => 0, 'tax_amount' => 0, 'refreshed_at' => now(),
                ]);
            }
            break;

        case Mart::DailyCancellations:
            seedDailyOrderCancellationsRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'order_status' => 'voided', 'cancel_refund_amount' => 1]]);
            seedDailyOrderCancellationsRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'order_status' => 'voided', 'cancel_refund_amount' => 1]]);
            break;

        case Mart::DailyCustomerVisits:
            seedDailyCustomerVisitRows($tenantA, [['business_date' => '2026-05-10', 'customer_key' => 'c-a', 'outlet_id' => 'outlet-a']]);
            seedDailyCustomerVisitRows($tenantB, [['business_date' => '2026-05-10', 'customer_key' => 'c-b', 'outlet_id' => 'outlet-a']]);
            break;

        case Mart::DailyActiveMembers:
            seedDailyActiveMembersRows($tenantA, [['business_date' => '2026-05-10', 'returning_members' => 1]]);
            seedDailyActiveMembersRows($tenantB, [['business_date' => '2026-05-10', 'returning_members' => 1]]);
            break;

        case Mart::MonthlyActiveMembers:
            foreach ([$tenantA, $tenantB] as $tenantId) {
                MonthlyActiveMembers::inWarehouse(TEST_WAREHOUSE)->insert([
                    'month' => '2026-05-01', 'tenant_id' => $tenantId,
                    'returning_members' => 1, 'active_members' => 1, 'total_members' => 1,
                    'active_percent' => 100, 'return_cycle_p25' => 1, 'return_cycle_p75' => 1, 'refreshed_at' => now(),
                ]);
            }
            break;

        case Mart::MonthlyMemberOverview:
            seedMonthlyMemberOverviewRows($tenantA, [['month' => '2026-05-01', 'new_members' => 1]]);
            seedMonthlyMemberOverviewRows($tenantB, [['month' => '2026-05-01', 'new_members' => 1]]);
            break;

        case Mart::DailyMemberOverview:
            seedDailyMemberOverviewRows($tenantA, [['business_date' => '2026-05-10', 'new_members' => 1]]);
            seedDailyMemberOverviewRows($tenantB, [['business_date' => '2026-05-10', 'new_members' => 1]]);
            break;

        case Mart::DailyMemberActivity:
            seedDailyMemberActivityRows($tenantA, [['business_date' => '2026-05-10', 'new_members' => 1]]);
            seedDailyMemberActivityRows($tenantB, [['business_date' => '2026-05-10', 'new_members' => 1]]);
            break;

        case Mart::MonthlyMemberMix:
            seedMemberMonthlyMixRows($tenantA, [['month' => '2026-05-01', 'new_members' => 1]]);
            seedMemberMonthlyMixRows($tenantB, [['month' => '2026-05-01', 'new_members' => 1]]);
            break;

        case Mart::DailyMemberChannelBreakdown:
            seedDailyMemberChannelBreakdownRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a']]);
            seedDailyMemberChannelBreakdownRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a']]);
            break;

        case Mart::MonthlyMemberChannelBreakdown:
            seedMonthlyMemberChannelBreakdownRows($tenantA, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a']]);
            seedMonthlyMemberChannelBreakdownRows($tenantB, [['month' => '2026-05-01', 'outlet_id' => 'outlet-a']]);
            break;

        case Mart::MemberVisitFrequency:
            seedMemberVisitFrequencyRows($tenantA, [['business_date' => '2026-05-10', 'member_key' => 'member-a']]);
            seedMemberVisitFrequencyRows($tenantB, [['business_date' => '2026-05-10', 'member_key' => 'member-b']]);
            break;

        case Mart::TopMembers:
            seedTopMembersRows($tenantA, [['business_date' => '2026-05-10', 'member_key' => 'member-a', 'net_sales' => 1]]);
            seedTopMembersRows($tenantB, [['business_date' => '2026-05-10', 'member_key' => 'member-b', 'net_sales' => 1]]);
            break;

        case Mart::DailyCustomerAcquisition:
            seedDailyCustomerAcquisitionRows($tenantA, [['business_date' => '2026-05-10', 'channel' => 'store']]);
            seedDailyCustomerAcquisitionRows($tenantB, [['business_date' => '2026-05-10', 'channel' => 'store']]);
            break;

        case Mart::DailyMembersByRegion:
            seedDailyMembersByRegionRows($tenantA, [['business_date' => '2026-05-10', 'state_code' => 'KUL']]);
            seedDailyMembersByRegionRows($tenantB, [['business_date' => '2026-05-10', 'state_code' => 'KUL']]);
            break;

        case Mart::DailyCustomerChurn:
            seedDailyCustomerChurnRows($tenantA, [['business_date' => '2026-05-10', 'churned_members' => 1]]);
            seedDailyCustomerChurnRows($tenantB, [['business_date' => '2026-05-10', 'churned_members' => 1]]);
            break;

        case Mart::CustomerCohorts:
            seedCustomerCohortRows($tenantA, [['cohort_month' => '2026-01-01', 'period_offset' => 0]]);
            seedCustomerCohortRows($tenantB, [['cohort_month' => '2026-01-01', 'period_offset' => 0]]);
            break;

        case Mart::CustomerRfm:
            seedCustomerRfmRows($tenantA, [['member_key' => 'member-a', 'recency_score' => 5, 'frequency_score' => 5, 'segment' => 'Champions']]);
            seedCustomerRfmRows($tenantB, [['member_key' => 'member-b', 'recency_score' => 5, 'frequency_score' => 5, 'segment' => 'Champions']]);
            break;

        case Mart::DimOutlet:
            seedDimOutlets($tenantA, [['source_outlet_id' => 'outlet-a']]);
            seedDimOutlets($tenantB, [['source_outlet_id' => 'outlet-a']]);
            break;

        case Mart::DimOutletGeo:
            seedDimOutletGeo($tenantA, [['source_outlet_id' => 'outlet-a', 'latitude' => 1.0, 'longitude' => 1.0]]);
            seedDimOutletGeo($tenantB, [['source_outlet_id' => 'outlet-a', 'latitude' => 1.0, 'longitude' => 1.0]]);
            break;

        case Mart::DailyLoyaltyTiers:
            seedDailyLoyaltyTiersRows($tenantA, [['business_date' => '2026-05-10', 'net_sales' => 1]]);
            seedDailyLoyaltyTiersRows($tenantB, [['business_date' => '2026-05-10', 'net_sales' => 1]]);
            break;

        case Mart::MonthlyLoyaltyTiers:
            seedMonthlyLoyaltyTiersRows($tenantA, [['month' => '2026-05-01', 'net_sales' => 1]]);
            seedMonthlyLoyaltyTiersRows($tenantB, [['month' => '2026-05-01', 'net_sales' => 1]]);
            break;

        case Mart::DailyLoyaltyPoints:
            seedDailyLoyaltyPointsRows($tenantA, [['business_date' => '2026-05-10']]);
            seedDailyLoyaltyPointsRows($tenantB, [['business_date' => '2026-05-10']]);
            break;

        case Mart::MonthlyLoyaltyPoints:
            seedMonthlyLoyaltyPointsRows($tenantA, [['month' => '2026-05-01']]);
            seedMonthlyLoyaltyPointsRows($tenantB, [['month' => '2026-05-01']]);
            break;

        case Mart::DimCustomers:
            seedDimCustomers($tenantA, [['source_customer_id' => 'customer-a']]);
            seedDimCustomers($tenantB, [['source_customer_id' => 'customer-a']]);
            break;

        case Mart::DimMenuCombos:
            seedDimMenuCombos($tenantA, [['product_id' => 'COM-001']]);
            seedDimMenuCombos($tenantB, [['product_id' => 'COM-001']]);
            break;

        case Mart::DimMenuComboComponents:
            seedDimMenuComboComponents($tenantA, [['combo_product_id' => 'COM-001', 'component_product_id' => 'P-001']]);
            seedDimMenuComboComponents($tenantB, [['combo_product_id' => 'COM-001', 'component_product_id' => 'P-001']]);
            break;

        case Mart::DimHhCustomerSegments:
            seedDimHhCustomerSegments($tenantA, [['segment_code' => 'SEG-001']]);
            seedDimHhCustomerSegments($tenantB, [['segment_code' => 'SEG-001']]);
            break;

        case Mart::DimHhLoyaltyRewards:
            seedDimHhLoyaltyRewards($tenantA, [['reward_code' => 'RWD-001']]);
            seedDimHhLoyaltyRewards($tenantB, [['reward_code' => 'RWD-001']]);
            break;

        case Mart::DimHhLoyaltyTiers:
            seedDimHhLoyaltyTiers($tenantA, [['tier_name' => 'Gold']]);
            seedDimHhLoyaltyTiers($tenantB, [['tier_name' => 'Gold']]);
            break;

        case Mart::BatchWatermark:
            seedBatchWatermark($tenantA, '2026-05-10');
            seedBatchWatermark($tenantB, '2026-05-10');
            break;

        case Mart::HourlyMemberActivity:
            seedHourlyMemberActivityRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 12]]);
            seedHourlyMemberActivityRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 12]]);
            break;

        case Mart::DailyInventoryItems:
            seedDailyInventoryItemsRows($tenantA, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a']]);
            seedDailyInventoryItemsRows($tenantB, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a']]);
            break;

        case Mart::DimProductModifiers:
            seedDimProductModifiers($tenantA, [['product_id' => 'P-001']]);
            seedDimProductModifiers($tenantB, [['product_id' => 'P-001']]);
            break;

        case Mart::DimProductListPrices:
            seedDimProductListPrices($tenantA, [['product_id' => 'P-001']]);
            seedDimProductListPrices($tenantB, [['product_id' => 'P-001']]);
            break;

        case Mart::DailyMemberStages:
            seedDailyMemberStagesRows($tenantA, [['business_date' => '2026-05-10']]);
            seedDailyMemberStagesRows($tenantB, [['business_date' => '2026-05-10']]);
            break;

        case Mart::DailyNewMembers:
            seedDailyNewMembersRows($tenantA, [['business_date' => '2026-05-10']]);
            seedDailyNewMembersRows($tenantB, [['business_date' => '2026-05-10']]);
            break;

        case Mart::DailyMemberRetention:
            seedDailyMemberRetentionRows($tenantA, [['business_date' => '2026-05-10']]);
            seedDailyMemberRetentionRows($tenantB, [['business_date' => '2026-05-10']]);
            break;

        case Mart::DailyMemberOrders:
            seedDailyMemberOrdersRows($tenantA, [['business_date' => '2026-05-10', 'member_key' => 'member-a']]);
            seedDailyMemberOrdersRows($tenantB, [['business_date' => '2026-05-10', 'member_key' => 'member-b']]);
            break;

        case Mart::DailyPointsOutstanding:
            seedDailyPointsOutstandingRows($tenantA, [['business_date' => '2026-05-10']]);
            seedDailyPointsOutstandingRows($tenantB, [['business_date' => '2026-05-10']]);
            break;

        case Mart::DimPerformanceTargets:
            seedDimPerformanceTargets($tenantA, [['metric' => 'net_sales', 'target_value' => 1]]);
            seedDimPerformanceTargets($tenantB, [['metric' => 'net_sales', 'target_value' => 1]]);
            break;

        case Mart::HourlySalesByPaymentMethod:
            seedHourlySalesByPaymentMethodRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 9, 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            seedHourlySalesByPaymentMethodRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 9, 'outlet_id' => 'outlet-a', 'net_sales' => 1]]);
            break;

        case Mart::HourlyCancellations:
            seedHourlyOrderCancellationsRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 9, 'outlet_id' => 'outlet-a', 'order_status' => 'cancelled', 'cancel_refund_amount' => 1]]);
            seedHourlyOrderCancellationsRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 9, 'outlet_id' => 'outlet-a', 'order_status' => 'cancelled', 'cancel_refund_amount' => 1]]);
            break;

        case Mart::HourlyMenuSubCategory:
            seedHourlyMenuSubCategoryRows($tenantA, [['business_date' => '2026-05-10', 'hour' => 9, 'outlet_id' => 'outlet-a', 'gross_amount' => 1]]);
            seedHourlyMenuSubCategoryRows($tenantB, [['business_date' => '2026-05-10', 'hour' => 9, 'outlet_id' => 'outlet-a', 'gross_amount' => 1]]);
            break;
    }
}

test('MartScope isolates every mart in the catalog by tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    foreach (Mart::cases() as $mart) {
        seedOneRowPerTenant($mart, $tenantA->id, $tenantB->id);

        $filtersA = new DashboardFilters(tenantId: $tenantA->id);
        $count = app(MartScope::class)->apply($mart, $filtersA, DateWindow::open())->count();

        expect($count)->toBe(1, "Mart::{$mart->name} leaked rows across tenants, or lost its own row.");
    }
});

test('MartScope denies an unresolved tenant loudly instead of returning an unscoped, cross-tenant query', function () {
    $tenant = Tenant::factory()->create();

    seedDailySalesRows($tenant->id, [['business_date' => '2026-05-10', 'outlet_id' => 'outlet-a', 'net_sales' => 100]]);
    seedDimOutlets($tenant->id, [['source_outlet_id' => 'outlet-a', 'start_operation_date' => '2020-01-01']]);

    $noTenant = new DashboardFilters;
    $zeroTenant = new DashboardFilters(tenantId: 0);

    // With no Tenant there is no warehouse to read either.
    expect(fn () => app(MartScope::class)->apply(Mart::DailySales, $noTenant))->toThrow(TenantNotPlaced::class)
        ->and(fn () => app(MartScope::class)->apply(Mart::DailySales, $zeroTenant))->toThrow(TenantNotPlaced::class)
        // DimOutlet is the mart behind SalesOutletPerformanceQuery::sssgEligibleOutletIds,
        // which once leaked every tenant's outlets on a null tenant (see the architecture
        // review this replaces).
        ->and(fn () => app(MartScope::class)->apply(Mart::DimOutlet, $noTenant))->toThrow(TenantNotPlaced::class);
});

test('DateWindow::forFilters anchors Monthly grain to the month anchor regardless of $filters->period', function () {
    // COMMIT 3: the dead usesMonthlyMart() guard is gone from DateWindow::forFilters()
    // — a Monthly-grain mart is windowed by its anchor whenever one is available, not
    // gated on the period. Before commit 3 this asserted isOpen() === true instead.
    $weekly = new DashboardFilters(period: 'weekly', startDate: '2026-05-01', endDate: '2026-05-31');

    $window = DateWindow::forFilters($weekly, Grain::Monthly);

    expect($window->isAnchored())->toBeTrue()
        ->and($window->anchor()->toDateString())->toBe('2026-05-01');
});

test('DateWindow::forFilters anchors Monthly grain to the month under a monthly period', function () {
    $monthly = new DashboardFilters(period: 'monthly', startDate: '2026-05-01', endDate: '2026-05-31');

    $window = DateWindow::forFilters($monthly, Grain::Monthly);

    expect($window->isAnchored())->toBeTrue()
        ->and($window->anchor()->toDateString())->toBe('2026-05-01');
});
