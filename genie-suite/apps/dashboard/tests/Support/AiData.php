<?php

use App\Models\Tenant;
use App\Services\AiData\AiDataGrants;
use App\Services\AiEngine\DailyBriefRecorder;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;

/**
 * A grant for a Daily Brief's call, as Laravel issues one when it starts the brief: by default for a Tenant whose
 * plan has the CDP, so it reads every card.
 *
 * @param  list<string>  $entitlements
 */
function grantFor(Tenant $tenant, array $entitlements = ['dashboard', 'cdp']): string
{
    $call = app(DailyBriefRecorder::class)->start($tenant->id, '2026-10-22', []);

    return app(AiDataGrants::class)->issue(
        call: $call,
        tenantId: $tenant->id,
        userId: null,
        entitlements: $entitlements,
        expiresAt: now()->addMinutes(5),
    );
}

/** The AI data API's OpenAPI document, as Scramble generates its `ai` API (ADR-042, ADR-026). */
function aiDocument(): array
{
    return app(Generator::class)(Scramble::getGeneratorConfig('ai'));
}

/**
 * Every outlet's and product's name and source id in the AI card fixture
 * holds "zq", which no word, key or hex token does: a body that holds it has
 * leaked one (ADR-042).
 */
const AI_CARD_SENTINEL = 'zq';

/**
 * A Tenant's sales, menu, operations, members and rewards over April and May
 * 2026 (and May 2025, for year on year) at three outlets, one opened in
 * March 2026, selling three products through two channels and two order
 * types, so every AI card has rows to write.
 */
function seedAiCardFixture(int $tenantId): void
{
    $outlets = [
        'zq-outlet-a' => ['name' => 'Zq Outlet A', 'region' => 'Central', 'opened' => '2020-01-01', 'scale' => 1],
        'zq-outlet-b' => ['name' => 'Zq Outlet B', 'region' => 'Central', 'opened' => '2021-06-01', 'scale' => 2],
        'zq-outlet-c' => ['name' => 'Zq Outlet C', 'region' => 'North', 'opened' => '2026-03-01', 'scale' => 3],
    ];
    $products = [
        'ZQSKU-1' => ['name' => 'Zq Nasi Lemak', 'category' => 'Rice', 'subcategory' => 'Mains'],
        'ZQSKU-2' => ['name' => 'Zq Teh Tarik', 'category' => 'Drinks', 'subcategory' => 'Hot Drinks'],
        'ZQSKU-3' => ['name' => 'Zq Roti Canai', 'category' => 'Bread', 'subcategory' => 'Mains'],
    ];
    $sales = [['store', 'dinein'], ['delivery', 'takeaway']];
    $months = ['2025-05-01', '2026-04-01', '2026-05-01'];
    $days = ['2025-05-31', '2026-04-15', '2026-04-30', '2026-05-15', '2026-05-31'];

    seedDimOutlets($tenantId, array_map(fn (string $id, array $outlet) => [
        'source_outlet_id' => $id,
        'outlet_name' => $outlet['name'],
        'region_name' => $outlet['region'],
        'start_operation_date' => $outlet['opened'],
    ], array_keys($outlets), $outlets));

    $n = 0;
    foreach ($products as $code => $product) {
        $n++;
        seedDimProduct($tenantId, [
            'product_key' => "zq-prod-{$n}",
            'source_product_id' => $code,
            'source_product_code' => $code,
            'source_product_name' => $product['name'],
            'product_name' => $product['name'],
            'display_name' => $product['name'],
            'category_name' => $product['category'],
        ]);
    }

    $monthlySales = $dailySales = $hourlySales = $monthlyMenu = $hourlyMenu = [];
    $dailySubcategories = $monthlySubcategories = $dailyPayments = $monthlyPayments = [];
    $lifecycle = $cancellations = [];

    foreach ($outlets as $outletId => $outlet) {
        $named = ['outlet_id' => $outletId, 'outlet_name' => $outlet['name']];

        foreach ($sales as $s => [$channel, $orderType]) {
            foreach ($months as $m => $month) {
                $net = 100 * $outlet['scale'] * ($m + 1) + 40 * $s;
                $monthlySales[] = [...$named, 'month' => $month, 'channel' => $channel, 'order_type' => $orderType,
                    'net_sales' => $net, 'total_orders' => 4 + $m + $s, 'gross_profit' => $net * 0.6];
            }
            foreach ($days as $d => $day) {
                $dailySales[] = [...$named, 'business_date' => $day, 'channel' => $channel, 'order_type' => $orderType,
                    'net_sales' => 20 * $outlet['scale'] + 5 * $d + 3 * $s, 'total_orders' => 2 + $s];
            }
            foreach ([11, 12, 19] as $h => $hour) {
                $hourlySales[] = [...$named, 'business_date' => '2026-05-31', 'hour' => $hour, 'channel' => $channel,
                    'order_type' => $orderType, 'net_sales' => 10 * $outlet['scale'] + $h, 'total_orders' => 1 + $h];
                $lifecycle[] = [...$named, 'business_date' => '2026-05-31', 'hour' => $hour, 'channel' => $channel,
                    'order_type' => $orderType, 'queue_seconds_sum' => 120 * ($h + 1), 'queue_order_count' => 2,
                    'prep_seconds_sum' => 300 * ($h + 1), 'prep_order_count' => 2];
            }
        }

        $p = 0;
        foreach ($products as $code => $product) {
            $p++;
            $item = [...$named, 'product_id' => $code, 'product_name' => $product['name'], 'category_name' => $product['category']];
            foreach ($months as $m => $month) {
                $gross = 30 * $p * $outlet['scale'] + 10 * $m;
                $monthlyMenu[] = [...$item, 'month' => $month, 'quantity' => 3 * $p + $m, 'gross_amount' => $gross,
                    'ideal_food_cost' => $gross * 0.3, 'gross_profit' => $gross * 0.7, 'gross_margin_pct' => 70 - 5 * $p];
            }
            foreach (['2026-04-30', '2026-05-31'] as $d => $day) {
                $hourlyMenu[] = [...$item, 'business_date' => $day, 'hour' => 12, 'quantity' => $p + $d,
                    'gross_amount' => 12 * $p + $d, 'ideal_food_cost' => 4 * $p, 'gross_profit' => 8 * $p + $d, 'gross_margin_pct' => 60];
            }
        }

        foreach (['Mains', 'Hot Drinks'] as $s => $subcategory) {
            foreach ($days as $d => $day) {
                $dailySubcategories[] = [...$named, 'business_date' => $day, 'subcategory' => $subcategory, 'gross_amount' => 15 + $d + $s];
            }
            foreach ($months as $m => $month) {
                $monthlySubcategories[] = [...$named, 'month' => $month, 'subcategory' => $subcategory, 'gross_amount' => 150 + $m + $s];
            }
        }

        foreach (['cash', 'card'] as $s => $method) {
            foreach ($days as $d => $day) {
                $dailyPayments[] = [...$named, 'business_date' => $day, 'payment_method' => $method, 'net_sales' => 25 + $d + $s];
            }
            foreach ($months as $m => $month) {
                $monthlyPayments[] = [...$named, 'month' => $month, 'payment_method' => $method, 'net_sales' => 250 + $m + $s];
            }
        }

        foreach (['2026-04-30', '2026-05-31'] as $day) {
            $cancellations[] = [...$named, 'business_date' => $day, 'order_status' => 'cancelled', 'cancel_refund_amount' => 12];
            $cancellations[] = [...$named, 'business_date' => $day, 'order_status' => 'refunded', 'cancel_refund_amount' => 8];
        }
    }

    seedMonthlySalesRows($tenantId, $monthlySales);
    seedDailySalesRows($tenantId, $dailySales);
    seedHourlySalesRows($tenantId, $hourlySales);
    seedHourlyOrderLifecycleRows($tenantId, $lifecycle);
    seedDailyOrderCancellationsRows($tenantId, $cancellations);
    seedMonthlyMenuRows($tenantId, $monthlyMenu);
    seedHourlyMenuRows($tenantId, $hourlyMenu);
    seedDailyMenuSubCategoryRows($tenantId, $dailySubcategories);
    seedMonthlyMenuSubCategoryRows($tenantId, $monthlySubcategories);
    seedDailySalesByPaymentMethodRows($tenantId, $dailyPayments);
    seedMonthlySalesByPaymentMethodRows($tenantId, $monthlyPayments);

    $members = [];
    foreach (array_keys($outlets) as $o => $outletId) {
        foreach (['2025-05-31', '2026-04-30', '2026-05-31'] as $d => $day) {
            $members[] = ['business_date' => $day, 'outlet_id' => $outletId, 'o' => $o, 'd' => $d];
        }
    }

    seedDailyNewMembersRows($tenantId, array_map(fn (array $r) => [
        'business_date' => $r['business_date'], 'outlet_id' => $r['outlet_id'], 'new_members' => 2 + $r['o'] + $r['d'],
    ], $members));
    seedDailyMemberRetentionRows($tenantId, array_map(fn (array $r) => [
        'business_date' => $r['business_date'], 'outlet_id' => $r['outlet_id'], 'members_year_ago' => 10, 'still_active' => 4 + $r['o'],
    ], $members));
    seedDailyMemberStagesRows($tenantId, array_merge(...array_map(fn (array $r) => array_map(fn (string $stage) => [
        'business_date' => $r['business_date'], 'outlet_id' => $r['outlet_id'], 'stage' => $stage,
        'members' => 3 + $r['o'], 'usual_monthly_spend' => 40,
    ], ['active', 'at_risk', 'lapsed']), $members)));
    seedDailyMemberOrdersRows($tenantId, array_map(fn (array $r) => [
        'business_date' => $r['business_date'], 'outlet_id' => $r['outlet_id'], 'member_key' => "member-{$r['o']}",
        'tier' => $r['o'] === 0 ? 'GOLD' : 'SILVER', 'orders' => 2 + $r['d'], 'points_earned' => 50, 'points_redeemed' => 20,
    ], $members));
    seedDailyActiveMembersRows($tenantId, array_map(fn (string $day) => [
        'business_date' => $day, 'returning_members' => 6, 'active_members' => 9, 'total_members' => 30,
    ], ['2025-05-31', '2026-04-30', '2026-05-31']));
    seedDailyLoyaltyTiersRows($tenantId, array_map(fn (array $tier) => [
        'business_date' => $tier[0], 'tier' => $tier[1], 'member_count' => 5, 'net_sales' => 120,
    ], [['2026-04-30', 'GOLD'], ['2026-04-30', 'SILVER'], ['2026-05-31', 'GOLD'], ['2026-05-31', 'SILVER']]));
    seedDailyPointsOutstandingRows($tenantId, array_map(fn (array $tier) => [
        'business_date' => $tier[0], 'tier' => $tier[1], 'members' => 5, 'points_outstanding' => 4000,
    ], [['2026-04-30', 'GOLD'], ['2026-04-30', 'SILVER'], ['2026-05-31', 'GOLD'], ['2026-05-31', 'SILVER']]));

    seedBatchWatermark($tenantId, '2026-05-31');
}
