<?php

use App\Models\Core\BatchWatermark;
use App\Models\Core\FctOrder;
use App\Models\Core\FctOrderItem;
use App\Models\Marts\CustomerCohort;
use App\Models\Marts\CustomerRfm;
use App\Models\Marts\DailyActiveMembers;
use App\Models\Marts\DailyCustomerAcquisition;
use App\Models\Marts\DailyCustomerChurn;
use App\Models\Marts\DailyCustomerVisitsByOutlet;
use App\Models\Marts\DailyInventoryItems;
use App\Models\Marts\DailyLoyaltyPoints;
use App\Models\Marts\DailyLoyaltyTiers;
use App\Models\Marts\DailyMemberActivity;
use App\Models\Marts\DailyMemberChannelBreakdown;
use App\Models\Marts\DailyMemberOrdersByOutlet;
use App\Models\Marts\DailyMemberOverview;
use App\Models\Marts\DailyMemberRetentionByOutlet;
use App\Models\Marts\DailyMembersByRegion;
use App\Models\Marts\DailyMemberStagesByOutlet;
use App\Models\Marts\DailyMenuSubCategory;
use App\Models\Marts\DailyNewItemPerformance;
use App\Models\Marts\DailyNewMembersByOutlet;
use App\Models\Marts\DailyOrderCancellationsByOutlet;
use App\Models\Marts\DailyPointsOutstandingByTier;
use App\Models\Marts\DailySalesByCustomerSegment;
use App\Models\Marts\DailySalesByOutlet;
use App\Models\Marts\DailySalesByPaymentMethod;
use App\Models\Marts\HourlyMemberActivity;
use App\Models\Marts\HourlyMenuPerformanceByOutlet;
use App\Models\Marts\HourlyMenuSubCategory;
use App\Models\Marts\HourlyOrderCancellationsByOutlet;
use App\Models\Marts\HourlyOrderLifecycleByOutlet;
use App\Models\Marts\HourlySalesByOutlet;
use App\Models\Marts\HourlySalesByPaymentMethod;
use App\Models\Marts\MemberMonthlyMix;
use App\Models\Marts\MemberVisitFrequency;
use App\Models\Marts\MonthlyLoyaltyPoints;
use App\Models\Marts\MonthlyLoyaltyTiers;
use App\Models\Marts\MonthlyMemberChannelBreakdown;
use App\Models\Marts\MonthlyMemberOverview;
use App\Models\Marts\MonthlyMenuPerformance;
use App\Models\Marts\MonthlyMenuSubCategory;
use App\Models\Marts\MonthlyNewItemPerformance;
use App\Models\Marts\MonthlySalesByCustomerSegment;
use App\Models\Marts\MonthlySalesByOutlet;
use App\Models\Marts\MonthlySalesByPaymentMethod;
use App\Models\Marts\TopMember;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Warehouse\Warehouses;
use Illuminate\Support\Facades\DB;

/** The test warehouse (TEST_WAREHOUSE), where dbt's tables are stubbed in the test database. */
function warehouseConnection()
{
    return DB::connection(Warehouses::connectionName(TEST_WAREHOUSE));
}

function ensureMartMonthlyMemberOverviewTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_member_overview (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            new_members integer NOT NULL DEFAULT 0,
            period_returning_members integer NOT NULL DEFAULT 0,
            repeat_visit_rate numeric NOT NULL DEFAULT 0,
            avg_spend_per_visit numeric NOT NULL DEFAULT 0,
            avg_clv numeric NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month)
        )
    ');
}

function ensureMartDailyMemberOverviewTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_member_overview (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            new_members integer NOT NULL DEFAULT 0,
            visitor_members integer NOT NULL DEFAULT 0,
            total_net_sales numeric NOT NULL DEFAULT 0,
            receipt_count integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date)
        )
    ');
}

function ensureMartMonthlyActiveMembersTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_active_members (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            returning_members integer NOT NULL DEFAULT 0,
            active_members integer NOT NULL DEFAULT 0,
            total_members integer NOT NULL DEFAULT 0,
            active_percent numeric,
            return_cycle_p25 double precision NOT NULL DEFAULT 0,
            return_cycle_p75 double precision NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month)
        )
    ');
}

function ensureMartDailyActiveMembersTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_active_members (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            returning_members integer NOT NULL DEFAULT 0,
            active_members integer NOT NULL DEFAULT 0,
            total_members integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date)
        )
    ');
}

function ensureMartDailyMemberActivityTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_member_activity (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            new_members integer NOT NULL DEFAULT 0,
            returning_members integer NOT NULL DEFAULT 0,
            total_active_members integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date)
        )
    ');
}

function ensureMartMemberMonthlyMixTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_member_monthly_mix (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            new_members integer NOT NULL DEFAULT 0,
            returning_members integer NOT NULL DEFAULT 0,
            total_active_members integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month)
        )
    ');
}

function ensureMartMemberChannelBreakdownTables(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_member_channel_breakdown (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            member_count integer NOT NULL DEFAULT 0,
            total_orders integer NOT NULL DEFAULT 0,
            gross_sales numeric,
            net_sales numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_member_channel_breakdown (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            member_count integer NOT NULL DEFAULT 0,
            total_orders integer NOT NULL DEFAULT 0,
            gross_sales numeric,
            net_sales numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month, outlet_id, channel)
        )
    ');
}

function ensureMartMemberVisitFrequencyTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_member_visit_frequency (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            member_key text NOT NULL,
            gap_days integer,
            is_returning boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, member_key)
        )
    ');
}

function ensureMartTopMembersTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_top_members (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            member_key text NOT NULL,
            net_sales numeric NOT NULL DEFAULT 0,
            orders integer NOT NULL DEFAULT 0,
            lifetime_net_sales numeric NOT NULL DEFAULT 0,
            lifetime_visit_days integer NOT NULL DEFAULT 0,
            lifetime_last_visit_date date,
            member_since date,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, member_key)
        )
    ');
}

function ensureMartDailyCustomerAcquisitionTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_customer_acquisition (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            channel text NOT NULL,
            channel_display text,
            new_members integer NOT NULL DEFAULT 0,
            second_visit_members integer NOT NULL DEFAULT 0,
            first_visit_spend_total numeric NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, channel)
        )
    ');
}

function ensureMartDailyMembersByRegionTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_members_by_region (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            state_code text NOT NULL,
            state_name text,
            member_count integer NOT NULL DEFAULT 0,
            member_receipts integer NOT NULL DEFAULT 0,
            member_net_sales numeric NOT NULL DEFAULT 0,
            total_receipts integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, state_code)
        )
    ');
}

function ensureMartDailyCustomerChurnTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_customer_churn (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            at_risk_members integer NOT NULL DEFAULT 0,
            churned_members integer NOT NULL DEFAULT 0,
            reactivated_members integer NOT NULL DEFAULT 0,
            total_members integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date)
        )
    ');
}

function ensureMartCustomerCohortsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_customer_cohorts (
            tenant_id bigint NOT NULL,
            cohort_month date NOT NULL,
            period_offset integer NOT NULL,
            cohort_size integer NOT NULL DEFAULT 0,
            active_members integer NOT NULL DEFAULT 0,
            retention_pct numeric NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, cohort_month, period_offset)
        )
    ');
}

function ensureMartCustomerRfmTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_customer_rfm (
            tenant_id bigint NOT NULL,
            member_key text NOT NULL,
            last_visit_date date,
            recency_days integer NOT NULL DEFAULT 0,
            frequency_visits integer NOT NULL DEFAULT 0,
            net_sales_12m numeric NOT NULL DEFAULT 0,
            primary_channel text,
            primary_channel_display text,
            recency_score integer NOT NULL,
            frequency_score integer NOT NULL,
            segment text NOT NULL,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, member_key)
        )
    ');
}

function ensureMartDailyCustomerVisitsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_customer_visits_by_outlet (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            customer_key text NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, order_type, customer_key)
        )
    ');
}

/**
 * Create dbt-owned analytics tables needed by dashboard/sales tests (empty stubs).
 */
/**
 * The Members and Rewards marts (step 18), as dbt builds them.
 */
function ensureMartMemberStepTables(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_member_stages_by_outlet (
            tenant_id bigint NOT NULL,
            business_date date NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            joined_through text NOT NULL,
            stage text NOT NULL,
            members integer NOT NULL DEFAULT 0,
            usual_monthly_spend numeric NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, joined_through, stage)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_new_members_by_outlet (
            tenant_id bigint NOT NULL,
            business_date date NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            joined_through text NOT NULL,
            new_members integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, joined_through)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_member_retention_by_outlet (
            tenant_id bigint NOT NULL,
            business_date date NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            joined_through text NOT NULL,
            members_year_ago integer NOT NULL DEFAULT 0,
            still_active integer NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, joined_through)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_member_orders_by_outlet (
            tenant_id bigint NOT NULL,
            business_date date NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            tier text NOT NULL,
            member_key text NOT NULL,
            orders integer NOT NULL DEFAULT 0,
            net_sales numeric NOT NULL DEFAULT 0,
            points_earned bigint NOT NULL DEFAULT 0,
            points_redeemed bigint NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, tier, member_key)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_points_outstanding_by_tier (
            tenant_id bigint NOT NULL,
            business_date date NOT NULL,
            tier text NOT NULL,
            members integer NOT NULL DEFAULT 0,
            points_outstanding bigint NOT NULL DEFAULT 0,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, tier)
        )
    ');
}

function ensureAnalyticsMartTables(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS marts');
    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');

    // mart_serving_* are views over the batch and speed layers in the warehouse
    // (Mart), tables here. The monthly ones have no primary key: a month still
    // open holds a batch row and a speed row per key.
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_monthly_sales_by_outlet (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_daily_sales_by_outlet (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, order_type)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_monthly_sales_by_payment_method (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            payment_method text NOT NULL,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_daily_sales_by_payment_method (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            payment_method text NOT NULL,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, payment_method)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_sales_by_customer_segment (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            segment text NOT NULL,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month, outlet_id, segment)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_sales_by_customer_segment (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            segment text NOT NULL,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, segment)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_loyalty_tiers (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            tier text NOT NULL,
            member_count integer,
            total_orders integer,
            gross_sales numeric,
            net_sales numeric,
            avg_order_value numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, tier)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_loyalty_tiers (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            tier text NOT NULL,
            member_count integer,
            total_orders integer,
            gross_sales numeric,
            net_sales numeric,
            avg_order_value numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month, tier)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_loyalty_points (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            points_earned integer,
            points_redeemed integer,
            transactions integer,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_loyalty_points (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            points_earned integer,
            points_redeemed integer,
            transactions integer,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_hourly_sales_by_outlet (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour, outlet_id, channel, order_type)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_hourly_member_activity (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            member_orders integer,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_hourly_order_lifecycle_by_outlet (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            queue_seconds_sum double precision,
            queue_order_count integer,
            prep_seconds_sum double precision,
            prep_order_count integer,
            serve_seconds_sum double precision,
            serve_order_count integer,
            wait_seconds_sum double precision,
            wait_order_count integer,
            delivery_seconds_sum double precision,
            delivery_order_count integer,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour, outlet_id, channel, order_type)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_inventory_items (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            inventory_item_key text NOT NULL,
            item_name text,
            category_name text,
            ending_quantity numeric,
            unit_price numeric,
            ending_value numeric,
            wastage_quantity numeric,
            wastage_value numeric,
            food_cost numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, inventory_item_key)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_monthly_menu_performance_by_outlet (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            product_id text NOT NULL,
            product_name text,
            category_name text,
            item_class text,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_daily_menu_performance_by_outlet (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            product_id text NOT NULL,
            product_name text,
            category_name text,
            item_class text,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, order_type, product_id)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_hourly_menu_performance_by_outlet (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            product_id text NOT NULL,
            product_name text,
            category_name text,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour, outlet_id, channel, order_type, product_id, category_name)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_monthly_menu_subcategory (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            subcategory text NOT NULL,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_daily_menu_subcategory (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            subcategory text NOT NULL,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, order_type, subcategory)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_new_item_performance (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            product_id text NOT NULL,
            product_name text,
            category_name text,
            first_sale_date date,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month, outlet_id, channel, order_type, product_id, category_name)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_new_item_performance (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            product_id text NOT NULL,
            product_name text,
            category_name text,
            first_sale_date date,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, order_type, product_id, category_name)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_food_cost_by_outlet (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            food_cost numeric,
            ideal_food_cost numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, month, outlet_id)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_food_cost_by_outlet (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            food_cost numeric,
            ideal_food_cost numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_monthly_campaign_performance_by_outlet (
            month date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            coupon_name text,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            total_coupon_amount numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_daily_campaign_performance_by_outlet (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL,
            channel_display text,
            order_type text NOT NULL,
            order_type_display text,
            coupon_name text,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            total_coupon_amount numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_daily_order_cancellations_by_outlet (
            business_date date NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            order_status text NOT NULL,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            cancel_refund_amount numeric,
            cancel_refund_orders integer,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, outlet_id, channel, order_type, order_status)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_hourly_order_cancellations_by_outlet (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            order_status text NOT NULL,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            cancel_refund_amount numeric,
            cancel_refund_orders integer,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour, outlet_id, channel, order_type, order_status)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_hourly_sales_by_payment_method (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            payment_method text NOT NULL,
            gross_sales numeric,
            amount_collected numeric,
            total_orders integer,
            net_sales numeric,
            avg_order_value numeric,
            total_discounts numeric,
            service_charge_amount numeric,
            tax_amount numeric,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour, outlet_id, payment_method)
        )
    ');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS marts.mart_serving_hourly_menu_subcategory (
            business_date date NOT NULL,
            hour integer NOT NULL,
            tenant_id bigint NOT NULL,
            outlet_id text NOT NULL,
            outlet_name text,
            channel text NOT NULL DEFAULT \'store\',
            channel_display text,
            order_type text NOT NULL DEFAULT \'dinein\',
            order_type_display text,
            subcategory text NOT NULL,
            quantity numeric,
            gross_amount numeric,
            ideal_food_cost numeric,
            gross_profit numeric,
            gross_margin_pct numeric,
            ideal_cost_complete boolean,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, business_date, hour, outlet_id, channel, order_type, subcategory)
        )
    ');

    ensureMartMonthlyActiveMembersTable();
    ensureMartDailyActiveMembersTable();
    ensureMartMonthlyMemberOverviewTable();
    ensureMartDailyMemberOverviewTable();
    ensureMartDailyMemberActivityTable();
    ensureMartMemberMonthlyMixTable();
    ensureMartMemberChannelBreakdownTables();
    ensureMartMemberVisitFrequencyTable();
    ensureMartTopMembersTable();
    ensureMartDailyCustomerAcquisitionTable();
    ensureMartDailyMembersByRegionTable();
    ensureMartDailyCustomerChurnTable();
    ensureMartCustomerCohortsTable();
    ensureMartCustomerRfmTable();
    ensureMartDailyCustomerVisitsTable();
    ensureMartMemberStepTables();
    ensureDimOutletsTable();
    ensureDimOutletGeoTable();
    ensureDimCustomersTable();
    ensureDimMenuCombosTable();
    ensureDimMenuComboComponentsTable();
    ensureDimProductModifiersTable();
    ensureDimProductListPricesTable();
    ensureDimPerformanceTargetsTable();
    ensureDimHhCustomerSegmentsTable();
    ensureDimHhLoyaltyRewardsTable();
    ensureDimHhLoyaltyTiersTable();
    ensureDimEiosValueAliasesTable();

    // Tables may already exist from earlier stub schemas — keep columns in sync.
    $connection->statement('ALTER TABLE marts.mart_monthly_food_cost_by_outlet ADD COLUMN IF NOT EXISTS ideal_food_cost numeric');
    $connection->statement('ALTER TABLE marts.mart_daily_food_cost_by_outlet ADD COLUMN IF NOT EXISTS ideal_food_cost numeric');
    $connection->statement('ALTER TABLE marts.mart_serving_hourly_menu_performance_by_outlet ADD COLUMN IF NOT EXISTS item_class text');
    $connection->statement('ALTER TABLE marts.mart_daily_active_members ADD COLUMN IF NOT EXISTS total_members integer NOT NULL DEFAULT 0');
    foreach ([
        'marts.mart_monthly_campaign_performance_by_outlet',
        'marts.mart_daily_campaign_performance_by_outlet',
    ] as $table) {
        $connection->statement("ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS channel_display text");
        $connection->statement("ALTER TABLE {$table} ADD COLUMN IF NOT EXISTS order_type_display text");
    }
    // New item and cancellation marts gained channel/order_type in their grain.
    foreach ([
        'mart_monthly_new_item_performance' => ['tenant_id', 'month', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        'mart_daily_new_item_performance' => ['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type', 'product_id', 'category_name'],
        'mart_serving_daily_order_cancellations_by_outlet' => ['tenant_id', 'business_date', 'outlet_id', 'channel', 'order_type', 'order_status'],
        'mart_serving_hourly_order_cancellations_by_outlet' => ['tenant_id', 'business_date', 'hour', 'outlet_id', 'channel', 'order_type', 'order_status'],
    ] as $table => $primaryKey) {
        $connection->statement("ALTER TABLE marts.{$table} ADD COLUMN IF NOT EXISTS channel text NOT NULL DEFAULT 'store'");
        $connection->statement("ALTER TABLE marts.{$table} ADD COLUMN IF NOT EXISTS channel_display text");
        $connection->statement("ALTER TABLE marts.{$table} ADD COLUMN IF NOT EXISTS order_type text NOT NULL DEFAULT 'dinein'");
        $connection->statement("ALTER TABLE marts.{$table} ADD COLUMN IF NOT EXISTS order_type_display text");
        ensureMartPrimaryKey($table, $primaryKey);
    }
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.batch_watermark (
            tenant_id bigint PRIMARY KEY,
            closed_through_date date NOT NULL,
            refreshed_at timestamptz
        )
    ');

    seedDefaultEiosValueAliases();
}

/**
 * Recreates a marts table's primary key when an earlier test schema left it on
 * a different column list (CREATE TABLE IF NOT EXISTS never revisits it).
 *
 * @param  list<string>  $columns
 */
function ensureMartPrimaryKey(string $table, array $columns): void
{
    $connection = warehouseConnection();

    $rows = $connection->select("
        SELECT tc.constraint_name, kcu.column_name
        FROM information_schema.table_constraints tc
        JOIN information_schema.key_column_usage kcu
            ON kcu.constraint_name = tc.constraint_name
            AND kcu.table_schema = tc.table_schema
            AND kcu.table_name = tc.table_name
        WHERE tc.table_schema = 'marts'
            AND tc.table_name = ?
            AND tc.constraint_type = 'PRIMARY KEY'
        ORDER BY kcu.ordinal_position
    ", [$table]);

    if (array_map(fn ($row) => $row->column_name, $rows) === $columns) {
        return;
    }

    if ($rows !== []) {
        $connection->statement("ALTER TABLE marts.{$table} DROP CONSTRAINT {$rows[0]->constraint_name}");
    }

    $connection->statement("ALTER TABLE marts.{$table} ADD PRIMARY KEY (".implode(', ', $columns).')');
}

function ensureDimEiosValueAliasesTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_eios_value_aliases (
            map_type text NOT NULL,
            alias text NOT NULL,
            display_value text NOT NULL,
            PRIMARY KEY (map_type, alias)
        )
    ');
}

/**
 * Mirrors data-pipeline/dbt/dashboard/seeds/seed_eios_value_displays.csv
 *
 * @return list<array{map_type: string, alias: string, display_value: string}>
 */
function defaultEiosValueAliases(): array
{
    return [
        ['map_type' => 'channel', 'alias' => 'store', 'display_value' => 'In-store'],
        ['map_type' => 'channel', 'alias' => 'grab', 'display_value' => 'GrabFood'],
        ['map_type' => 'channel', 'alias' => 'mobile', 'display_value' => 'Mini Program'],
        ['map_type' => 'channel', 'alias' => 'mobile_web', 'display_value' => 'Mini Program'],
        ['map_type' => 'channel', 'alias' => 'app', 'display_value' => 'Mobile App'],
        ['map_type' => 'order_type', 'alias' => 'delivery', 'display_value' => 'Delivery'],
        ['map_type' => 'order_type', 'alias' => 'dinein', 'display_value' => 'Dine-in'],
        ['map_type' => 'order_type', 'alias' => 'pickup', 'display_value' => 'Pickup'],
        ['map_type' => 'order_type', 'alias' => 'takeaway', 'display_value' => 'Takeaway'],
    ];
}

function seedDefaultEiosValueAliases(): void
{
    ensureDimEiosValueAliasesTable();

    $connection = warehouseConnection();

    foreach (defaultEiosValueAliases() as $row) {
        $connection->table('core.dim_eios_value_aliases')->updateOrInsert(
            ['map_type' => $row['map_type'], 'alias' => $row['alias']],
            ['display_value' => $row['display_value']],
        );
    }
}

function martChannelDisplay(string $channel): string
{
    return match ($channel) {
        'store', 'pos' => 'In-store',
        'grab', 'grabfood' => 'GrabFood',
        'mobile', 'mobile_web', 'mini-program' => 'Mini Program',
        'app' => 'Mobile App',
        default => $channel,
    };
}

function martCanonicalOrderType(string $orderType): string
{
    if (preg_match('/^(.*)_(now|timed)$/', $orderType, $matches) === 1) {
        return $matches[1];
    }

    return $orderType;
}

function martOrderTypeDisplay(string $orderType): string
{
    return match (martCanonicalOrderType($orderType)) {
        'delivery' => 'Delivery',
        'dinein' => 'Dine-in',
        'pickup' => 'Pickup',
        'takeaway' => 'Takeaway',
        default => $orderType,
    };
}

/**
 * channel / order_type grain columns for a seeded mart row (defaults: store, dinein).
 *
 * @param  array{channel?: string, channel_display?: string, order_type?: string, order_type_display?: string}  $row
 * @return array{channel: string, channel_display: string, order_type: string, order_type_display: string}
 */
function martDimensionColumns(array $row): array
{
    $channel = $row['channel'] ?? 'store';
    $orderType = martCanonicalOrderType($row['order_type'] ?? 'dinein');

    return [
        'channel' => $channel,
        'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
        'order_type' => $orderType,
        'order_type_display' => $row['order_type_display'] ?? martOrderTypeDisplay($orderType),
    ];
}

function ensureDimOutletsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_outlets (
            outlet_key text PRIMARY KEY,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            ingested_at timestamptz,
            source_outlet_id text NOT NULL,
            outlet_name text,
            outlet_code text,
            region_name text,
            region_code text,
            start_operation_date date,
            stop_operation_date date,
            updated_at timestamptz
        )
    ');
    $connection->statement('ALTER TABLE core.dim_outlets ADD COLUMN IF NOT EXISTS outlet_code text');
    $connection->statement('ALTER TABLE core.dim_outlets ADD COLUMN IF NOT EXISTS region_name text');
    $connection->statement('ALTER TABLE core.dim_outlets ADD COLUMN IF NOT EXISTS region_code text');
    $connection->statement('ALTER TABLE core.dim_outlets ADD COLUMN IF NOT EXISTS display_name text');
    $connection->statement('ALTER TABLE core.dim_outlets ADD COLUMN IF NOT EXISTS override_region text');
}

function ensureDimCustomersTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_customers (
            customer_key text PRIMARY KEY,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            ingested_at timestamptz,
            source_customer_id text NOT NULL,
            customer_code text,
            full_name text,
            phone text,
            normalized_phone text,
            preferred_lang text,
            membership_tier text,
            price_tier_id text,
            loyalty_points integer,
            lifetime_spend numeric,
            is_active boolean,
            joined_at timestamptz,
            last_visit timestamptz,
            updated_at timestamptz
        )
    ');
}

function ensureDimOutletGeoTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_outlet_geo (
            outlet_key text PRIMARY KEY,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            source_outlet_id text NOT NULL,
            latitude numeric(9,6),
            longitude numeric(9,6),
            geo_source text,
            geo_precision text,
            postcode_normalized text,
            postcode_place_name text,
            state_code text,
            state_name text,
            map_pane text,
            outlet_status text,
            updated_at timestamptz
        )
    ');
}

function ensureDimMenuCombosTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_menu_combos (
            product_key text PRIMARY KEY,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            combo_id text NOT NULL,
            product_id text NOT NULL,
            product_name text,
            combo_code text,
            combo_type text,
            bundle_price numeric,
            max_slots integer,
            slot_count integer,
            is_active boolean,
            created_at timestamptz,
            updated_at timestamptz,
            refreshed_at timestamptz
        )
    ');
}

function ensureDimMenuComboComponentsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_menu_combo_components (
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            combo_product_id text NOT NULL,
            combo_name text,
            combo_id text NOT NULL,
            bundle_price numeric,
            slot_id text NOT NULL,
            slot_name text,
            slot_sort integer,
            component_product_id text NOT NULL,
            component_name text,
            qty integer NOT NULL,
            unit_price numeric,
            refreshed_at timestamptz
        )
    ');
}

function ensureDimProductModifiersTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_product_modifiers (
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            product_id text NOT NULL,
            group_id text NOT NULL,
            group_name text,
            group_sort integer,
            modifier_id text NOT NULL,
            modifier_name text,
            flat_upcharge numeric,
            is_default boolean,
            modifier_sort integer,
            refreshed_at timestamptz
        )
    ');
}

function ensureDimProductListPricesTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_product_list_prices (
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            product_id text NOT NULL,
            row_kind text NOT NULL,
            tier_id text,
            label text NOT NULL,
            price numeric NOT NULL,
            sort_order integer,
            refreshed_at timestamptz
        )
    ');
}

function ensureDimPerformanceTargetsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_performance_targets (
            tenant_id bigint NOT NULL,
            metric text NOT NULL,
            cadence text NOT NULL,
            target_value numeric NOT NULL,
            higher_better boolean NOT NULL,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, metric)
        )
    ');
}

function ensureDimHhCustomerSegmentsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_hh_customer_segments (
            tenant_id bigint NOT NULL,
            segment_code text NOT NULL,
            segment_name text NOT NULL,
            segment_type text NOT NULL,
            definition text NOT NULL,
            qualifying_rule text NOT NULL,
            primary_day_part text,
            typical_channels text NOT NULL,
            typical_categories text NOT NULL,
            pct_of_member_base numeric NOT NULL,
            indicative_members integer NOT NULL,
            avg_order_value numeric NOT NULL,
            visits_per_month numeric NOT NULL,
            avg_basket_items numeric NOT NULL,
            recommended_action text NOT NULL,
            status text NOT NULL,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, segment_code)
        )
    ');
}

function ensureDimHhLoyaltyRewardsTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_hh_loyalty_rewards (
            reward_key text PRIMARY KEY,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            reward_code text NOT NULL,
            reward_name text NOT NULL,
            reward_type text,
            points_price integer,
            terms text,
            eligible_tiers text,
            redemption_channels text,
            validity text,
            kind text NOT NULL,
            cost_basis text NOT NULL,
            cost_item_code text,
            cost_item_name text,
            face_value numeric,
            reward_cost numeric,
            refreshed_at timestamptz
        )
    ');
}

function ensureDimHhLoyaltyTiersTable(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_hh_loyalty_tiers (
            tenant_id bigint NOT NULL,
            tier_name text NOT NULL,
            tier_rank integer NOT NULL,
            qualification_points_12m integer NOT NULL,
            equivalent_annual_spend_rm numeric NOT NULL,
            points_earn_per_rm numeric NOT NULL,
            benefits text,
            validity_months integer,
            enrolment_channels text,
            refreshed_at timestamptz,
            PRIMARY KEY (tenant_id, tier_name)
        )
    ');
}

/**
 * RefreshDatabase does not wipe dbt-owned analytics tables — clear them between tests.
 */
function resetAnalyticsFixtures(): void
{
    ensureAnalyticsMartTables();
    // dim_products and dim_recipes, truncated below: on a new test database they don't exist yet.
    ensureRecipeDimTables();

    $connection = warehouseConnection();
    $tables = [
        'marts.mart_serving_monthly_sales_by_outlet',
        'marts.mart_serving_daily_sales_by_outlet',
        'marts.mart_serving_monthly_sales_by_payment_method',
        'marts.mart_serving_daily_sales_by_payment_method',
        'marts.mart_monthly_sales_by_customer_segment',
        'marts.mart_daily_sales_by_customer_segment',
        'marts.mart_serving_hourly_sales_by_outlet',
        'marts.mart_serving_monthly_menu_performance_by_outlet',
        'marts.mart_serving_daily_menu_performance_by_outlet',
        'marts.mart_serving_hourly_menu_performance_by_outlet',
        'marts.mart_serving_monthly_menu_subcategory',
        'marts.mart_serving_daily_menu_subcategory',
        'marts.mart_monthly_new_item_performance',
        'marts.mart_daily_new_item_performance',
        'marts.mart_monthly_food_cost_by_outlet',
        'marts.mart_daily_food_cost_by_outlet',
        'marts.mart_monthly_campaign_performance_by_outlet',
        'marts.mart_daily_campaign_performance_by_outlet',
        'marts.mart_serving_daily_order_cancellations_by_outlet',
        'marts.mart_serving_hourly_order_cancellations_by_outlet',
        'marts.mart_serving_hourly_sales_by_payment_method',
        'marts.mart_serving_hourly_menu_subcategory',
        'marts.mart_monthly_active_members',
        'marts.mart_daily_active_members',
        'marts.mart_monthly_member_overview',
        'marts.mart_daily_member_overview',
        'marts.mart_daily_member_activity',
        'marts.mart_member_monthly_mix',
        'marts.mart_daily_member_channel_breakdown',
        'marts.mart_monthly_member_channel_breakdown',
        'marts.mart_member_visit_frequency',
        'marts.mart_top_members',
        'marts.mart_daily_customer_acquisition',
        'marts.mart_daily_members_by_region',
        'marts.mart_daily_customer_churn',
        'marts.mart_customer_cohorts',
        'marts.mart_customer_rfm',
        'marts.mart_daily_customer_visits_by_outlet',
        'marts.mart_daily_member_stages_by_outlet',
        'marts.mart_daily_new_members_by_outlet',
        'marts.mart_daily_member_retention_by_outlet',
        'marts.mart_daily_member_orders_by_outlet',
        'marts.mart_daily_points_outstanding_by_tier',
        'marts.mart_daily_loyalty_tiers',
        'marts.mart_monthly_loyalty_tiers',
        'marts.mart_daily_loyalty_points',
        'marts.mart_monthly_loyalty_points',
        'marts.mart_hourly_member_activity',
        'marts.mart_serving_hourly_order_lifecycle_by_outlet',
        'marts.mart_daily_inventory_items',
        'core.dim_customers',
        'core.dim_outlets',
        'core.dim_outlet_geo',
        'core.dim_menu_combos',
        'core.dim_menu_combo_components',
        'core.dim_product_modifiers',
        'core.dim_product_list_prices',
        'core.dim_performance_targets',
        'core.dim_hh_customer_segments',
        'core.dim_hh_loyalty_rewards',
        'core.dim_hh_loyalty_tiers',
        'core.dim_eios_value_aliases',
        'core.dim_products',
        'core.dim_recipes',
        'core.batch_watermark',
    ];

    foreach ($tables as $table) {
        $connection->statement("TRUNCATE TABLE {$table}");
    }

    seedDefaultEiosValueAliases();
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     channel?: string,
 *     order_type?: string,
 *     gross_sales?: float|int,
 *     amount_collected?: float|int,
 *     total_orders?: int,
 *     net_sales?: float|int,
 *     avg_order_value?: float|int,
 *     total_discounts?: float|int,
 * }>  $rows
 */
function seedMonthlySalesRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlySalesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $net = $row['net_sales'] ?? $row['gross_sales'] ?? 0;
            $orders = $row['total_orders'] ?? 1;
            $channel = $row['channel'] ?? 'store';
            $orderType = martCanonicalOrderType($row['order_type'] ?? 'dinein');

            return [
                'month' => $row['month'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'order_type' => $orderType,
                'order_type_display' => $row['order_type_display'] ?? martOrderTypeDisplay($orderType),
                'gross_sales' => $row['gross_sales'] ?? $net,
                'amount_collected' => $row['amount_collected'] ?? $net,
                'total_orders' => $orders,
                'net_sales' => $net,
                'avg_order_value' => $row['avg_order_value'] ?? ($orders > 0 ? $net / $orders : 0),
                'total_discounts' => $row['total_discounts'] ?? 0,
                'service_charge_amount' => 0,
                'tax_amount' => 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     product_id: string,
 *     product_name: string,
 *     category_name: string,
 *     quantity?: int,
 *     gross_amount?: float|int,
 *     ideal_food_cost?: float|int,
 *     gross_profit?: float|int,
 *     gross_margin_pct?: float|int,
 *     ideal_cost_complete?: bool,
 * }>  $rows
 */
function seedMonthlyMenuRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyMenuPerformance::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'product_id' => $row['product_id'],
            'product_name' => $row['product_name'],
            'category_name' => $row['category_name'],
            'item_class' => $row['item_class'] ?? null,
            'quantity' => $row['quantity'] ?? 0,
            'gross_amount' => $row['gross_amount'] ?? 0,
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? 0,
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     hour: int,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     product_id: string,
 *     product_name?: string,
 *     category_name?: string,
 *     quantity?: int,
 *     gross_amount: float|int,
 *     ideal_food_cost?: float|int,
 *     gross_profit?: float|int,
 *     gross_margin_pct?: float|int,
 *     ideal_cost_complete?: bool,
 * }>  $rows
 */
function seedHourlyMenuRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlyMenuPerformanceByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'hour' => $row['hour'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'product_id' => $row['product_id'],
            'product_name' => $row['product_name'] ?? $row['product_id'],
            'category_name' => $row['category_name'] ?? 'Uncategorized',
            'item_class' => $row['item_class'] ?? null,
            'quantity' => $row['quantity'] ?? 1,
            'gross_amount' => $row['gross_amount'],
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? $row['gross_amount'],
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     subcategory?: string,
 *     quantity?: int,
 *     gross_amount: float|int,
 *     ideal_food_cost?: float|int,
 *     gross_profit?: float|int,
 *     gross_margin_pct?: float|int,
 *     ideal_cost_complete?: bool,
 * }>  $rows
 */
function seedDailyMenuSubCategoryRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMenuSubCategory::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'subcategory' => $row['subcategory'] ?? 'Uncategorized',
            'quantity' => $row['quantity'] ?? 1,
            'gross_amount' => $row['gross_amount'],
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? $row['gross_amount'],
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     subcategory?: string,
 *     quantity?: int,
 *     gross_amount: float|int,
 *     ideal_food_cost?: float|int,
 *     gross_profit?: float|int,
 *     gross_margin_pct?: float|int,
 *     ideal_cost_complete?: bool,
 * }>  $rows
 */
function seedMonthlyMenuSubCategoryRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyMenuSubCategory::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'subcategory' => $row['subcategory'] ?? 'Uncategorized',
            'quantity' => $row['quantity'] ?? 1,
            'gross_amount' => $row['gross_amount'],
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? $row['gross_amount'],
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     product_id: string,
 *     product_name?: string,
 *     category_name?: string,
 *     first_sale_date?: string,
 *     quantity?: int,
 *     gross_amount: float|int,
 *     ideal_food_cost?: float|int,
 *     gross_profit?: float|int,
 *     gross_margin_pct?: float|int,
 *     ideal_cost_complete?: bool,
 * }>  $rows
 */
function seedDailyNewItemPerformanceRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyNewItemPerformance::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'product_id' => $row['product_id'],
            'product_name' => $row['product_name'] ?? $row['product_id'],
            'category_name' => $row['category_name'] ?? 'Uncategorized',
            'first_sale_date' => $row['first_sale_date'] ?? $row['business_date'],
            'quantity' => $row['quantity'] ?? 1,
            'gross_amount' => $row['gross_amount'],
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? $row['gross_amount'],
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     product_id: string,
 *     product_name?: string,
 *     category_name?: string,
 *     first_sale_date?: string,
 *     quantity?: int,
 *     gross_amount: float|int,
 *     ideal_food_cost?: float|int,
 *     gross_profit?: float|int,
 *     gross_margin_pct?: float|int,
 *     ideal_cost_complete?: bool,
 * }>  $rows
 */
function seedMonthlyNewItemPerformanceRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyNewItemPerformance::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'product_id' => $row['product_id'],
            'product_name' => $row['product_name'] ?? $row['product_id'],
            'category_name' => $row['category_name'] ?? 'Uncategorized',
            'first_sale_date' => $row['first_sale_date'] ?? $row['month'],
            'quantity' => $row['quantity'] ?? 1,
            'gross_amount' => $row['gross_amount'],
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? $row['gross_amount'],
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     net_sales: float|int,
 *     total_orders?: int,
 * }>  $rows
 */
function seedDailySalesRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailySalesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';
            $orderType = martCanonicalOrderType($row['order_type'] ?? 'dinein');

            return [
                'business_date' => $row['business_date'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'order_type' => $orderType,
                'order_type_display' => $row['order_type_display'] ?? martOrderTypeDisplay($orderType),
                'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
                'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
                'total_orders' => $row['total_orders'] ?? 1,
                'net_sales' => $row['net_sales'],
                'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
                'total_discounts' => 0,
                'service_charge_amount' => 0,
                'tax_amount' => 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     payment_method?: string,
 *     net_sales: float|int,
 *     total_orders?: int,
 * }>  $rows
 */
function seedDailySalesByPaymentMethodRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailySalesByPaymentMethod::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            'payment_method' => $row['payment_method'] ?? 'cash',
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
            'total_orders' => $row['total_orders'] ?? 1,
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     payment_method?: string,
 *     net_sales: float|int,
 *     total_orders?: int,
 * }>  $rows
 */
function seedMonthlySalesByPaymentMethodRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlySalesByPaymentMethod::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            'payment_method' => $row['payment_method'] ?? 'cash',
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
            'total_orders' => $row['total_orders'] ?? 1,
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     segment?: string,
 *     net_sales: float|int,
 *     total_orders?: int,
 * }>  $rows
 */
function seedDailySalesByCustomerSegmentRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailySalesByCustomerSegment::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            'segment' => $row['segment'] ?? 'guest',
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
            'total_orders' => $row['total_orders'] ?? 1,
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     segment?: string,
 *     net_sales: float|int,
 *     total_orders?: int,
 * }>  $rows
 */
function seedMonthlySalesByCustomerSegmentRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlySalesByCustomerSegment::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            'segment' => $row['segment'] ?? 'guest',
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
            'total_orders' => $row['total_orders'] ?? 1,
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     tier?: string,
 *     member_count?: int,
 *     total_orders?: int,
 *     net_sales: float|int,
 * }>  $rows
 */
function seedDailyLoyaltyTiersRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyLoyaltyTiers::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'tier' => $row['tier'] ?? 'Bronze',
            'member_count' => $row['member_count'] ?? 1,
            'total_orders' => $row['total_orders'] ?? 1,
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     tier?: string,
 *     member_count?: int,
 *     total_orders?: int,
 *     net_sales: float|int,
 * }>  $rows
 */
function seedMonthlyLoyaltyTiersRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyLoyaltyTiers::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'tier' => $row['tier'] ?? 'Bronze',
            'member_count' => $row['member_count'] ?? 1,
            'total_orders' => $row['total_orders'] ?? 1,
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     points_earned?: int,
 *     points_redeemed?: int,
 *     transactions?: int,
 * }>  $rows
 */
function seedDailyLoyaltyPointsRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyLoyaltyPoints::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'points_earned' => $row['points_earned'] ?? 1,
            'points_redeemed' => $row['points_redeemed'] ?? 0,
            'transactions' => $row['transactions'] ?? 1,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     points_earned?: int,
 *     points_redeemed?: int,
 *     transactions?: int,
 * }>  $rows
 */
function seedMonthlyLoyaltyPointsRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyLoyaltyPoints::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'points_earned' => $row['points_earned'] ?? 1,
            'points_redeemed' => $row['points_redeemed'] ?? 0,
            'transactions' => $row['transactions'] ?? 1,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     hour: int,
 *     member_orders?: int,
 * }>  $rows
 */
function seedHourlyMemberActivityRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlyMemberActivity::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'hour' => $row['hour'],
            'tenant_id' => $tenantId,
            'member_orders' => $row['member_orders'] ?? 1,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id?: string,
 *     inventory_item_key?: string,
 *     item_name?: string,
 *     category_name?: string,
 *     ending_quantity?: float,
 *     unit_price?: float,
 *     wastage_quantity?: float,
 *     food_cost?: float,
 * }>  $rows
 */
function seedDailyInventoryItemsRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyInventoryItems::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $endingQuantity = $row['ending_quantity'] ?? 1;
            $unitPrice = $row['unit_price'] ?? 1;
            $wastageQuantity = $row['wastage_quantity'] ?? 0;

            return [
                'business_date' => $row['business_date'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'] ?? 'outlet-a',
                'outlet_name' => $row['outlet_name'] ?? ($row['outlet_id'] ?? 'outlet-a'),
                'inventory_item_key' => $row['inventory_item_key'] ?? 'item-a',
                'item_name' => $row['item_name'] ?? ($row['inventory_item_key'] ?? 'item-a'),
                'category_name' => $row['category_name'] ?? 'uncategorized',
                'ending_quantity' => $endingQuantity,
                'unit_price' => $unitPrice,
                'ending_value' => $endingQuantity * $unitPrice,
                'wastage_quantity' => $wastageQuantity,
                'wastage_value' => $wastageQuantity * $unitPrice,
                'food_cost' => $row['food_cost'] ?? 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     customer_key: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     channel?: string,
 *     order_type?: string,
 * }>  $rows
 */
function seedDailyCustomerVisitRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyCustomerVisitsByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';
            $orderType = martCanonicalOrderType($row['order_type'] ?? 'dinein');

            return [
                'business_date' => $row['business_date'],
                'tenant_id' => $tenantId,
                'customer_key' => $row['customer_key'],
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'order_type' => $orderType,
                'order_type_display' => $row['order_type_display'] ?? martOrderTypeDisplay($orderType),
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     returning_members?: int,
 *     active_members?: int,
 *     total_members?: int,
 * }>  $rows
 */
function seedDailyActiveMembersRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyActiveMembers::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'returning_members' => $row['returning_members'] ?? 0,
            'active_members' => $row['active_members'] ?? 0,
            'total_members' => $row['total_members'] ?? 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     new_members?: int,
 *     returning_members?: int,
 *     total_active_members?: int,
 * }>  $rows
 */
function seedDailyMemberActivityRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMemberActivity::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'new_members' => $row['new_members'] ?? 0,
            'returning_members' => $row['returning_members'] ?? 0,
            'total_active_members' => $row['total_active_members']
                ?? ($row['new_members'] ?? 0) + ($row['returning_members'] ?? 0),
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     new_members?: int,
 *     returning_members?: int,
 *     total_active_members?: int,
 * }>  $rows
 */
function seedMemberMonthlyMixRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MemberMonthlyMix::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'new_members' => $row['new_members'] ?? 0,
            'returning_members' => $row['returning_members'] ?? 0,
            'total_active_members' => $row['total_active_members']
                ?? ($row['new_members'] ?? 0) + ($row['returning_members'] ?? 0),
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     channel?: string,
 *     member_count?: int,
 *     total_orders?: int,
 *     net_sales?: float|int,
 * }>  $rows
 */
function seedDailyMemberChannelBreakdownRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMemberChannelBreakdown::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';

            return [
                'business_date' => $row['business_date'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'member_count' => $row['member_count'] ?? 1,
                'total_orders' => $row['total_orders'] ?? 1,
                'gross_sales' => $row['gross_sales'] ?? $row['net_sales'] ?? 0,
                'net_sales' => $row['net_sales'] ?? 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     channel?: string,
 *     member_count?: int,
 *     total_orders?: int,
 *     net_sales?: float|int,
 * }>  $rows
 */
function seedMonthlyMemberChannelBreakdownRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyMemberChannelBreakdown::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';

            return [
                'month' => $row['month'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'member_count' => $row['member_count'] ?? 1,
                'total_orders' => $row['total_orders'] ?? 1,
                'gross_sales' => $row['gross_sales'] ?? $row['net_sales'] ?? 0,
                'net_sales' => $row['net_sales'] ?? 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     member_key: string,
 *     gap_days?: int|null,
 *     is_returning?: bool,
 * }>  $rows
 */
function seedMemberVisitFrequencyRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MemberVisitFrequency::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'member_key' => $row['member_key'],
            'gap_days' => $row['gap_days'] ?? null,
            'is_returning' => $row['is_returning'] ?? (($row['gap_days'] ?? null) !== null && $row['gap_days'] <= 30),
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     member_key: string,
 *     net_sales?: float|int,
 *     orders?: int,
 *     lifetime_net_sales?: float|int,
 *     lifetime_visit_days?: int,
 *     lifetime_last_visit_date?: string,
 *     member_since?: string,
 * }>  $rows
 */
function seedTopMembersRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    TopMember::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'member_key' => $row['member_key'],
            'net_sales' => $row['net_sales'] ?? 0,
            'orders' => $row['orders'] ?? 1,
            'lifetime_net_sales' => $row['lifetime_net_sales'] ?? ($row['net_sales'] ?? 0),
            'lifetime_visit_days' => $row['lifetime_visit_days'] ?? 1,
            'lifetime_last_visit_date' => $row['lifetime_last_visit_date'] ?? $row['business_date'],
            'member_since' => $row['member_since'] ?? $row['business_date'],
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     channel?: string,
 *     channel_display?: string,
 *     new_members?: int,
 *     second_visit_members?: int,
 *     first_visit_spend_total?: float|int,
 * }>  $rows
 */
function seedDailyCustomerAcquisitionRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyCustomerAcquisition::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';

            return [
                'business_date' => $row['business_date'],
                'tenant_id' => $tenantId,
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'new_members' => $row['new_members'] ?? 1,
                'second_visit_members' => $row['second_visit_members'] ?? 0,
                'first_visit_spend_total' => $row['first_visit_spend_total'] ?? 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     state_code: string,
 *     state_name?: string,
 *     member_count?: int,
 *     member_receipts?: int,
 *     member_net_sales?: float|int,
 *     total_receipts?: int,
 * }>  $rows
 */
function seedDailyMembersByRegionRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMembersByRegion::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'state_code' => $row['state_code'],
            'state_name' => $row['state_name'] ?? $row['state_code'],
            'member_count' => $row['member_count'] ?? 1,
            'member_receipts' => $row['member_receipts'] ?? 1,
            'member_net_sales' => $row['member_net_sales'] ?? 0,
            'total_receipts' => $row['total_receipts'] ?? ($row['member_receipts'] ?? 1),
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     at_risk_members?: int,
 *     churned_members?: int,
 *     reactivated_members?: int,
 *     total_members?: int,
 * }>  $rows
 */
function seedDailyCustomerChurnRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyCustomerChurn::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'at_risk_members' => $row['at_risk_members'] ?? 0,
            'churned_members' => $row['churned_members'] ?? 0,
            'reactivated_members' => $row['reactivated_members'] ?? 0,
            'total_members' => $row['total_members'] ?? 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     cohort_month: string,
 *     period_offset: int,
 *     cohort_size?: int,
 *     active_members?: int,
 *     retention_pct?: float,
 * }>  $rows
 */
function seedCustomerCohortRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    CustomerCohort::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $cohortSize = $row['cohort_size'] ?? 1;
            $activeMembers = $row['active_members'] ?? 0;

            return [
                'tenant_id' => $tenantId,
                'cohort_month' => $row['cohort_month'],
                'period_offset' => $row['period_offset'],
                'cohort_size' => $cohortSize,
                'active_members' => $activeMembers,
                'retention_pct' => $row['retention_pct'] ?? ($cohortSize > 0 ? $activeMembers / $cohortSize : 0),
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     member_key: string,
 *     recency_score: int,
 *     frequency_score: int,
 *     segment: string,
 *     recency_days?: int,
 *     frequency_visits?: int,
 *     net_sales_12m?: float,
 *     primary_channel?: string,
 *     primary_channel_display?: string,
 *     last_visit_date?: string,
 * }>  $rows
 */
function seedCustomerRfmRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    CustomerRfm::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'tenant_id' => $tenantId,
            'member_key' => $row['member_key'],
            'last_visit_date' => $row['last_visit_date'] ?? now()->toDateString(),
            'recency_days' => $row['recency_days'] ?? 0,
            'frequency_visits' => $row['frequency_visits'] ?? 1,
            'net_sales_12m' => $row['net_sales_12m'] ?? 0,
            'primary_channel' => $row['primary_channel'] ?? 'pos',
            'primary_channel_display' => $row['primary_channel_display'] ?? ($row['primary_channel'] ?? 'POS'),
            'recency_score' => $row['recency_score'],
            'frequency_score' => $row['frequency_score'],
            'segment' => $row['segment'],
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     month: string,
 *     new_members?: int,
 *     period_returning_members?: int,
 *     repeat_visit_rate?: float|int,
 *     avg_spend_per_visit?: float|int,
 *     avg_clv?: float|int,
 * }>  $rows
 */
function seedMonthlyMemberOverviewRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    MonthlyMemberOverview::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'month' => $row['month'],
            'tenant_id' => $tenantId,
            'new_members' => $row['new_members'] ?? 0,
            'period_returning_members' => $row['period_returning_members'] ?? 0,
            'repeat_visit_rate' => $row['repeat_visit_rate'] ?? 0,
            'avg_spend_per_visit' => $row['avg_spend_per_visit'] ?? 0,
            'avg_clv' => $row['avg_clv'] ?? 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     new_members?: int,
 *     visitor_members?: int,
 *     total_net_sales?: float|int,
 *     receipt_count?: int,
 * }>  $rows
 */
function seedDailyMemberOverviewRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMemberOverview::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'tenant_id' => $tenantId,
            'new_members' => $row['new_members'] ?? 0,
            'visitor_members' => $row['visitor_members'] ?? 0,
            'total_net_sales' => $row['total_net_sales'] ?? 0,
            'receipt_count' => $row['receipt_count'] ?? 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     order_status: string,
 *     channel?: string,
 *     order_type?: string,
 *     cancel_refund_amount: float|int,
 *     cancel_refund_orders?: int,
 * }>  $rows
 */
function seedDailyOrderCancellationsRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyOrderCancellationsByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            return [
                'business_date' => $row['business_date'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'order_status' => $row['order_status'],
                ...martDimensionColumns($row),
                'cancel_refund_amount' => $row['cancel_refund_amount'],
                'cancel_refund_orders' => $row['cancel_refund_orders'] ?? 1,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     business_date: string,
 *     hour: int,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     channel?: string,
 *     order_type?: string,
 *     net_sales: float|int,
 *     total_orders?: int,
 * }>  $rows
 */
function seedHourlySalesRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlySalesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(hourlySalesMartRows($tenantId, $rows));
}

/** The Tenant's last Closed Day. */
function seedBatchWatermark(int $tenantId, string $closedThroughDate): void
{
    ensureAnalyticsMartTables();

    BatchWatermark::inWarehouse(TEST_WAREHOUSE)->insert([
        'tenant_id' => $tenantId,
        'closed_through_date' => $closedThroughDate,
        'refreshed_at' => now(),
    ]);
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return list<array<string, mixed>>
 */
function hourlySalesMartRows(int $tenantId, array $rows): array
{
    return array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';
            $orderType = martCanonicalOrderType($row['order_type'] ?? 'dinein');

            return [
                'business_date' => $row['business_date'],
                'hour' => $row['hour'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'order_type' => $orderType,
                'order_type_display' => $row['order_type_display'] ?? martOrderTypeDisplay($orderType),
                'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
                'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
                'total_orders' => $row['total_orders'] ?? 1,
                'net_sales' => $row['net_sales'],
                'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
                'total_discounts' => 0,
                'service_charge_amount' => 0,
                'tax_amount' => 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    );
}

/**
 * @param  list<array{
 *     business_date: string,
 *     hour: int,
 *     outlet_id: string,
 *     outlet_name?: string,
 *     channel?: string,
 *     order_type?: string,
 *     queue_seconds_sum?: float|int,
 *     queue_order_count?: int,
 *     prep_seconds_sum?: float|int,
 *     prep_order_count?: int,
 *     serve_seconds_sum?: float|int,
 *     serve_order_count?: int,
 *     wait_seconds_sum?: float|int,
 *     wait_order_count?: int,
 *     delivery_seconds_sum?: float|int,
 *     delivery_order_count?: int,
 * }>  $rows
 */
function seedHourlyOrderLifecycleRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlyOrderLifecycleByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            $channel = $row['channel'] ?? 'store';
            $orderType = martCanonicalOrderType($row['order_type'] ?? 'dinein');

            return [
                'business_date' => $row['business_date'],
                'hour' => $row['hour'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'channel' => $channel,
                'channel_display' => $row['channel_display'] ?? martChannelDisplay($channel),
                'order_type' => $orderType,
                'order_type_display' => $row['order_type_display'] ?? martOrderTypeDisplay($orderType),
                'queue_seconds_sum' => $row['queue_seconds_sum'] ?? 0,
                'queue_order_count' => $row['queue_order_count'] ?? 0,
                'prep_seconds_sum' => $row['prep_seconds_sum'] ?? 0,
                'prep_order_count' => $row['prep_order_count'] ?? 0,
                'serve_seconds_sum' => $row['serve_seconds_sum'] ?? 0,
                'serve_order_count' => $row['serve_order_count'] ?? 0,
                'wait_seconds_sum' => $row['wait_seconds_sum'] ?? 0,
                'wait_order_count' => $row['wait_order_count'] ?? 0,
                'delivery_seconds_sum' => $row['delivery_seconds_sum'] ?? 0,
                'delivery_order_count' => $row['delivery_order_count'] ?? 0,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * @param  list<array{
 *     source_outlet_id: string,
 *     outlet_key?: string,
 *     data_source_id?: int,
 *     outlet_name?: string,
 *     display_name?: string|null,
 *     outlet_code?: string|null,
 *     region_name?: string|null,
 *     override_region?: string|null,
 *     region_code?: string|null,
 *     start_operation_date?: string|null,
 *     stop_operation_date?: string|null,
 * }>  $outlets
 */
function seedDimOutlets(int $tenantId, array $outlets): void
{
    ensureDimOutletsTable();

    $connection = warehouseConnection();

    foreach ($outlets as $outlet) {
        $sourceOutletId = $outlet['source_outlet_id'];
        $outletKey = $outlet['outlet_key'] ?? hash('sha256', "{$tenantId}:{$sourceOutletId}");

        $connection->table('core.dim_outlets')->updateOrInsert(
            ['outlet_key' => $outletKey],
            [
                'tenant_id' => $tenantId,
                'data_source_id' => $outlet['data_source_id'] ?? 1,
                'ingested_at' => now(),
                'source_outlet_id' => $sourceOutletId,
                'outlet_name' => $outlet['outlet_name'] ?? $sourceOutletId,
                'display_name' => $outlet['display_name'] ?? $outlet['outlet_name'] ?? $sourceOutletId,
                'outlet_code' => $outlet['outlet_code'] ?? null,
                'region_name' => $outlet['region_name'] ?? null,
                'override_region' => $outlet['override_region'] ?? null,
                'region_code' => $outlet['region_code'] ?? null,
                'start_operation_date' => $outlet['start_operation_date'] ?? '2020-01-01',
                'stop_operation_date' => $outlet['stop_operation_date'] ?? null,
                'updated_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     customer_key?: string,
 *     source_customer_id?: string,
 *     data_source_id?: int,
 *     membership_tier?: string|null,
 *     loyalty_points?: int,
 * }>  $customers
 */
function seedDimCustomers(int $tenantId, array $customers): void
{
    ensureDimCustomersTable();

    $connection = warehouseConnection();

    foreach ($customers as $customer) {
        $sourceCustomerId = $customer['source_customer_id'] ?? 'customer-a';
        $customerKey = $customer['customer_key'] ?? hash('sha256', "{$tenantId}:{$sourceCustomerId}");

        $connection->table('core.dim_customers')->updateOrInsert(
            ['customer_key' => $customerKey],
            [
                'tenant_id' => $tenantId,
                'data_source_id' => $customer['data_source_id'] ?? 1,
                'ingested_at' => now(),
                'source_customer_id' => $sourceCustomerId,
                'membership_tier' => $customer['membership_tier'] ?? null,
                'loyalty_points' => $customer['loyalty_points'] ?? 0,
                'updated_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     product_key?: string,
 *     product_id: string,
 *     combo_id?: string,
 *     data_source_id?: int,
 *     product_name?: string|null,
 *     combo_code?: string|null,
 *     combo_type?: string|null,
 *     bundle_price?: float|null,
 *     max_slots?: int|null,
 *     slot_count?: int|null,
 *     is_active?: bool,
 * }>  $combos
 */
function seedDimMenuCombos(int $tenantId, array $combos): void
{
    ensureDimMenuCombosTable();

    $connection = warehouseConnection();

    foreach ($combos as $combo) {
        $productId = $combo['product_id'];
        $productKey = $combo['product_key'] ?? hash('sha256', "{$tenantId}:{$productId}");

        $connection->table('core.dim_menu_combos')->updateOrInsert(
            ['product_key' => $productKey],
            [
                'tenant_id' => $tenantId,
                'data_source_id' => $combo['data_source_id'] ?? 1,
                'combo_id' => $combo['combo_id'] ?? $productId,
                'product_id' => $productId,
                'product_name' => $combo['product_name'] ?? $productId,
                'combo_code' => $combo['combo_code'] ?? $productId,
                'combo_type' => $combo['combo_type'] ?? 'CONFIGURABLE',
                'bundle_price' => $combo['bundle_price'] ?? 0,
                'max_slots' => $combo['max_slots'] ?? 0,
                'slot_count' => $combo['slot_count'] ?? 0,
                'is_active' => $combo['is_active'] ?? true,
                'created_at' => now(),
                'updated_at' => now(),
                'refreshed_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     product_id: string,
 *     group_id?: string,
 *     group_name?: string,
 *     group_sort?: int,
 *     modifier_id?: string,
 *     modifier_name?: string,
 *     flat_upcharge?: float|int,
 *     is_default?: bool,
 *     modifier_sort?: int,
 * }>  $modifiers
 */
/**
 * @param  list<array{
 *     combo_product_id: string,
 *     combo_name?: string,
 *     combo_id?: string,
 *     bundle_price?: float|int,
 *     slot_id?: string,
 *     slot_name?: string,
 *     slot_sort?: int,
 *     component_product_id: string,
 *     component_name?: string,
 *     qty?: int,
 *     unit_price?: float|int|null,
 * }>  $components
 */
function seedDimMenuComboComponents(int $tenantId, array $components): void
{
    ensureDimMenuComboComponentsTable();

    $connection = warehouseConnection();

    foreach ($components as $index => $component) {
        $connection->table('core.dim_menu_combo_components')->insert([
            'tenant_id' => $tenantId,
            'data_source_id' => $component['data_source_id'] ?? 1,
            'combo_product_id' => $component['combo_product_id'],
            'combo_name' => $component['combo_name'] ?? $component['combo_product_id'],
            'combo_id' => $component['combo_id'] ?? 'combo-'.$index,
            'bundle_price' => $component['bundle_price'] ?? 0,
            'slot_id' => $component['slot_id'] ?? 'slot-'.$index,
            'slot_name' => $component['slot_name'] ?? 'Main',
            'slot_sort' => $component['slot_sort'] ?? $index + 1,
            'component_product_id' => $component['component_product_id'],
            'component_name' => $component['component_name'] ?? $component['component_product_id'],
            'qty' => $component['qty'] ?? 1,
            'unit_price' => $component['unit_price'] ?? null,
            'refreshed_at' => now(),
        ]);
    }
}

function seedDimProductModifiers(int $tenantId, array $modifiers): void
{
    ensureDimProductModifiersTable();

    $connection = warehouseConnection();

    foreach ($modifiers as $index => $modifier) {
        $productId = $modifier['product_id'];
        $groupId = $modifier['group_id'] ?? 'grp-1';
        $modifierId = $modifier['modifier_id'] ?? "mod-{$index}";

        $connection->table('core.dim_product_modifiers')->insert([
            'tenant_id' => $tenantId,
            'data_source_id' => $modifier['data_source_id'] ?? 1,
            'product_id' => $productId,
            'group_id' => $groupId,
            'group_name' => $modifier['group_name'] ?? 'Drink Size',
            'group_sort' => $modifier['group_sort'] ?? 1,
            'modifier_id' => $modifierId,
            'modifier_name' => $modifier['modifier_name'] ?? 'Regular',
            'flat_upcharge' => $modifier['flat_upcharge'] ?? 0,
            'is_default' => $modifier['is_default'] ?? false,
            'modifier_sort' => $modifier['modifier_sort'] ?? $index + 1,
            'refreshed_at' => now(),
        ]);
    }
}

/**
 * @param  list<array{
 *     product_id: string,
 *     row_kind?: string,
 *     tier_id?: string|null,
 *     label?: string,
 *     price?: float|int,
 *     sort_order?: int,
 * }>  $prices
 */
function seedDimProductListPrices(int $tenantId, array $prices): void
{
    ensureDimProductListPricesTable();

    $connection = warehouseConnection();

    foreach ($prices as $index => $price) {
        $connection->table('core.dim_product_list_prices')->insert([
            'tenant_id' => $tenantId,
            'data_source_id' => $price['data_source_id'] ?? 1,
            'product_id' => $price['product_id'],
            'row_kind' => $price['row_kind'] ?? 'tier',
            'tier_id' => $price['tier_id'] ?? (string) ($index + 1),
            'label' => $price['label'] ?? 'Tier 1 · Standard',
            'price' => $price['price'] ?? 11.90,
            'sort_order' => $price['sort_order'] ?? $index + 1,
            'refreshed_at' => now(),
        ]);
    }
}

/**
 * @param  list<array{
 *     metric: string,
 *     cadence?: string,
 *     target_value: float|int,
 *     higher_better?: bool,
 * }>  $targets
 */
function seedDimPerformanceTargets(int $tenantId, array $targets): void
{
    ensureDimPerformanceTargetsTable();

    $connection = warehouseConnection();

    foreach ($targets as $target) {
        $metric = $target['metric'];

        $connection->table('core.dim_performance_targets')->updateOrInsert(
            [
                'tenant_id' => $tenantId,
                'metric' => $metric,
            ],
            [
                'cadence' => $target['cadence'] ?? 'weekly',
                'target_value' => $target['target_value'],
                'higher_better' => $target['higher_better'] ?? true,
                'refreshed_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     segment_code: string,
 *     segment_name?: string,
 *     segment_type?: string,
 *     definition?: string,
 *     qualifying_rule?: string,
 *     primary_day_part?: string,
 *     typical_channels?: string,
 *     typical_categories?: string,
 *     pct_of_member_base?: float|int,
 *     indicative_members?: int,
 *     avg_order_value?: float|int,
 *     visits_per_month?: float|int,
 *     avg_basket_items?: float|int,
 *     recommended_action?: string,
 *     status?: string,
 * }>  $segments
 */
function seedDimHhCustomerSegments(int $tenantId, array $segments): void
{
    ensureDimHhCustomerSegmentsTable();

    $connection = warehouseConnection();

    foreach ($segments as $segment) {
        $code = $segment['segment_code'];

        $connection->table('core.dim_hh_customer_segments')->updateOrInsert(
            [
                'tenant_id' => $tenantId,
                'segment_code' => $code,
            ],
            [
                'segment_name' => $segment['segment_name'] ?? 'Friday Burger Regulars',
                'segment_type' => $segment['segment_type'] ?? 'Behavioural — Day + Category',
                'definition' => $segment['definition'] ?? 'Members whose burger purchases cluster on Friday evenings.',
                'qualifying_rule' => $segment['qualifying_rule'] ?? '≥3 burger-category orders in 90 days',
                'primary_day_part' => $segment['primary_day_part'] ?? 'Evening 17:00–22:00',
                'typical_channels' => $segment['typical_channels'] ?? 'pos|kiosk',
                'typical_categories' => $segment['typical_categories'] ?? 'Burgers|Sides',
                'pct_of_member_base' => $segment['pct_of_member_base'] ?? 4.8,
                'indicative_members' => $segment['indicative_members'] ?? 10800,
                'avg_order_value' => $segment['avg_order_value'] ?? 34.50,
                'visits_per_month' => $segment['visits_per_month'] ?? 2.1,
                'avg_basket_items' => $segment['avg_basket_items'] ?? 2.8,
                'recommended_action' => $segment['recommended_action'] ?? 'Friday-only burger bundle push',
                'status' => $segment['status'] ?? 'Active',
                'refreshed_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     reward_code: string,
 *     reward_key?: string,
 *     data_source_id?: int,
 *     reward_name?: string,
 *     kind?: string,
 *     cost_basis?: string,
 *     cost_item_code?: string|null,
 *     cost_item_name?: string|null,
 *     face_value?: float|int|null,
 *     reward_cost?: float|int|null,
 * }>  $rewards
 */
function seedDimHhLoyaltyRewards(int $tenantId, array $rewards): void
{
    ensureDimHhLoyaltyRewardsTable();

    $connection = warehouseConnection();

    foreach ($rewards as $reward) {
        $rewardCode = $reward['reward_code'];
        $rewardKey = $reward['reward_key'] ?? hash('sha256', "{$tenantId}:{$rewardCode}");

        $connection->table('core.dim_hh_loyalty_rewards')->updateOrInsert(
            ['reward_key' => $rewardKey],
            [
                'tenant_id' => $tenantId,
                'data_source_id' => $reward['data_source_id'] ?? 1,
                'reward_code' => $rewardCode,
                'reward_name' => $reward['reward_name'] ?? $rewardCode,
                'kind' => $reward['kind'] ?? 'free_item',
                'cost_basis' => $reward['cost_basis'] ?? 'item_unit_cost',
                'cost_item_code' => $reward['cost_item_code'] ?? null,
                'cost_item_name' => $reward['cost_item_name'] ?? null,
                'face_value' => $reward['face_value'] ?? null,
                'reward_cost' => $reward['reward_cost'] ?? null,
                'refreshed_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     tier_name: string,
 *     tier_rank?: int,
 *     qualification_points_12m?: int,
 *     equivalent_annual_spend_rm?: float|int,
 *     points_earn_per_rm?: float|int,
 *     benefits?: string|null,
 * }>  $tiers
 */
function seedDimHhLoyaltyTiers(int $tenantId, array $tiers): void
{
    ensureDimHhLoyaltyTiersTable();

    $connection = warehouseConnection();

    foreach ($tiers as $tier) {
        $tierName = $tier['tier_name'];

        $connection->table('core.dim_hh_loyalty_tiers')->updateOrInsert(
            ['tenant_id' => $tenantId, 'tier_name' => $tierName],
            [
                'tier_rank' => $tier['tier_rank'] ?? 1,
                'qualification_points_12m' => $tier['qualification_points_12m'] ?? 0,
                'equivalent_annual_spend_rm' => $tier['equivalent_annual_spend_rm'] ?? 0,
                'points_earn_per_rm' => $tier['points_earn_per_rm'] ?? 1,
                'benefits' => $tier['benefits'] ?? null,
                'validity_months' => $tier['validity_months'] ?? 12,
                'enrolment_channels' => $tier['enrolment_channels'] ?? 'pos',
                'refreshed_at' => now(),
            ],
        );
    }
}

/**
 * @param  list<array{
 *     source_outlet_id: string,
 *     outlet_key?: string,
 *     data_source_id?: int,
 *     latitude?: float|null,
 *     longitude?: float|null,
 *     geo_source?: string|null,
 *     geo_precision?: string|null,
 *     map_pane?: string|null,
 *     state_code?: string|null,
 *     state_name?: string|null,
 * }>  $rows
 */
function seedDimOutletGeo(int $tenantId, array $rows): void
{
    ensureDimOutletGeoTable();

    $connection = warehouseConnection();

    foreach ($rows as $row) {
        $sourceOutletId = $row['source_outlet_id'];
        $outletKey = $row['outlet_key'] ?? hash('sha256', "{$tenantId}:{$sourceOutletId}");

        $connection->table('core.dim_outlet_geo')->updateOrInsert(
            ['outlet_key' => $outletKey],
            [
                'tenant_id' => $tenantId,
                'data_source_id' => $row['data_source_id'] ?? 1,
                'source_outlet_id' => $sourceOutletId,
                'latitude' => $row['latitude'] ?? null,
                'longitude' => $row['longitude'] ?? null,
                'geo_source' => $row['geo_source'] ?? ($row['latitude'] !== null ? 'postcode_centroid' : null),
                'geo_precision' => $row['geo_precision'] ?? ($row['latitude'] !== null ? 'postcode' : null),
                'postcode_normalized' => $row['postcode_normalized'] ?? null,
                'postcode_place_name' => $row['postcode_place_name'] ?? null,
                'state_code' => $row['state_code'] ?? null,
                'state_name' => $row['state_name'] ?? null,
                'map_pane' => $row['map_pane'] ?? null,
                'outlet_status' => $row['outlet_status'] ?? 'true',
                'updated_at' => now(),
            ],
        );
    }
}

function may2026PeriodQueryParams(): array
{
    return [
        'period' => 'monthly',
        'startDate' => '2026-05-01',
        'endDate' => '2026-05-31',
        'compareStartDate' => '2026-04-01',
        'compareEndDate' => '2026-04-30',
    ];
}

function may2026DashboardFilters(?int $tenantId = null): DashboardFilters
{
    return new DashboardFilters(
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        compareStartDate: '2026-04-01',
        compareEndDate: '2026-04-30',
        tenantId: $tenantId,
    );
}

function may2026YoYDashboardFilters(?int $tenantId = null): DashboardFilters
{
    return new DashboardFilters(
        period: 'monthly',
        startDate: '2026-05-01',
        endDate: '2026-05-31',
        compareStartDate: '2025-05-01',
        compareEndDate: '2025-05-31',
        tenantId: $tenantId,
    );
}

/**
 * Create the dbt-owned core.fct_orders / core.fct_order_items tables
 * (empty stubs) needed by transaction detail tests.
 */
function ensureFctOrderTables(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');

    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.fct_orders (
            order_key text PRIMARY KEY,
            outlet_key text,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            ingested_at timestamptz,
            source_order_id text,
            source_outlet_id text,
            source_outlet_name text,
            business_date date,
            ordered_at timestamptz,
            gross_amount numeric,
            discount_amount numeric,
            service_charge_amount numeric,
            currency text,
            tax_amount numeric,
            tax_rate numeric,
            total_before_rounding_amount numeric,
            rounding_amount numeric,
            total_amount numeric,
            order_status text,
            channel text,
            channel_display text,
            order_type text,
            order_type_display text,
            payment_method text,
            source_channel text,
            source_coupon_name text,
            coupon_name text,
            coupon_amount numeric,
            source_user_id text,
            customer_phone text,
            source_order_status text,
            source_payment_method text,
            updated_at timestamptz
        )
    ');

    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.fct_order_items (
            order_item_key text PRIMARY KEY,
            order_key text NOT NULL,
            outlet_key text,
            product_key text,
            recipe_key text,
            tenant_id bigint NOT NULL,
            data_source_id bigint NOT NULL,
            ingested_at timestamptz,
            source_order_item_id text,
            source_order_id text,
            source_outlet_id text,
            business_date date,
            source_line_seq text,
            source_line_sub_seq text,
            line_rank integer,
            source_product_id text,
            source_product_code text,
            source_item_status text,
            product_name text,
            category_name text,
            metadata jsonb,
            quantity numeric,
            unit_price numeric,
            gross_amount numeric,
            discount_amount numeric,
            line_total_amount numeric,
            ideal_unit_cost numeric,
            ideal_food_cost numeric,
            ideal_cost_complete boolean,
            gross_profit numeric,
            item_status text,
            ordered_at timestamptz,
            updated_at timestamptz
        )
    ');
}

/**
 * core.fct_orders' completed_at (naive local time, as dbt builds it), and core.fct_speed_orders, the speed layer's
 * orders for Open Days, with only the columns demo-tenant:check reads. Both emptied.
 */
function resetCoreCompletedAtFixtures(): void
{
    ensureFctOrderTables();

    $connection = warehouseConnection();
    $connection->statement('ALTER TABLE core.fct_orders ADD COLUMN IF NOT EXISTS completed_at timestamp');
    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.fct_speed_orders (
            order_key text PRIMARY KEY,
            tenant_id bigint NOT NULL,
            business_date date,
            completed_at timestamp
        )
    ');
    $connection->statement('TRUNCATE TABLE core.fct_order_items, core.fct_orders, core.fct_speed_orders');
}

/**
 * RefreshDatabase does not wipe dbt-owned fct_orders tables — clear them between tests.
 */
function resetFctOrderFixtures(): void
{
    ensureFctOrderTables();

    $connection = warehouseConnection();
    $connection->statement('TRUNCATE TABLE core.fct_order_items');
    $connection->statement('TRUNCATE TABLE core.fct_orders');
}

/**
 * @param  array<string, mixed>  $order
 * @param  array<string, mixed>  $item
 */
function seedFctOrderWithItem(int $tenantId, array $order, array $item): void
{
    ensureFctOrderTables();

    $businessDate = (string) $order['business_date'];
    $orderKey = (string) $order['order_key'];

    FctOrder::inWarehouse(TEST_WAREHOUSE)->insert(array_merge([
        'outlet_key' => null,
        'tenant_id' => $tenantId,
        'data_source_id' => 1,
        'ingested_at' => now(),
        'source_order_id' => $orderKey,
        'source_outlet_id' => 'outlet-a',
        'source_outlet_name' => 'Outlet A',
        'ordered_at' => "{$businessDate} 12:00:00",
        'discount_amount' => 0,
        'service_charge_amount' => 0,
        'currency' => 'MYR',
        'tax_amount' => 0,
        'tax_rate' => null,
        'total_before_rounding_amount' => $order['gross_amount'],
        'rounding_amount' => 0,
        'total_amount' => $order['gross_amount'],
        'payment_method' => 'cash',
        'source_channel' => '0',
        'source_order_status' => 'NEW',
        'source_payment_method' => 'cash',
        'updated_at' => now(),
    ], $order));

    FctOrderItem::inWarehouse(TEST_WAREHOUSE)->insert(array_merge([
        'order_key' => $orderKey,
        'outlet_key' => null,
        'product_key' => null,
        'tenant_id' => $tenantId,
        'data_source_id' => 1,
        'ingested_at' => now(),
        'source_order_item_id' => (string) $item['order_item_key'],
        'source_order_id' => $orderKey,
        'source_outlet_id' => 'outlet-a',
        'business_date' => $businessDate,
        'source_line_seq' => '1',
        'source_line_sub_seq' => '0',
        'source_product_id' => (string) $item['source_product_code'],
        'source_item_status' => 'active',
        'product_name' => 'Mix Burger',
        'category_name' => 'Burgers',
        'metadata' => null,
        'quantity' => 1,
        'unit_price' => $item['gross_amount'],
        'discount_amount' => 0,
        'line_total_amount' => $item['gross_amount'],
        'item_status' => 'active',
        'ordered_at' => "{$businessDate} 12:00:00",
        'updated_at' => now(),
    ], $item));
}

function ensureRecipeDimTables(): void
{
    $connection = warehouseConnection();

    $connection->statement('CREATE SCHEMA IF NOT EXISTS core');

    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_products (
            product_key text PRIMARY KEY,
            tenant_id bigint,
            data_source_id bigint,
            ingested_at timestamptz,
            source_product_id text,
            source_product_code text,
            source_product_type text,
            source_product_subcategory text,
            source_product_name text,
            source_product_category text,
            product_name text,
            display_name text,
            category_name text,
            category_display_name text,
            description text,
            image_url text,
            product_status text,
            source_data_stamp text,
            source_updated_at timestamptz,
            recipe_key text,
            updated_at timestamptz
        )
    ');

    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_recipes (
            recipe_key text PRIMARY KEY,
            product_key text,
            tenant_id bigint,
            data_source_id bigint,
            ingested_at timestamptz,
            source_recipe_id text,
            recipe_type text,
            recipe_code text,
            recipe_description text,
            source_product_type text,
            source_product_code text,
            source_product_size_code text,
            source_product_variant_code text,
            recipe_status text,
            topping_code text,
            updated_at timestamptz
        )
    ');

    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_recipe_components (
            recipe_component_key text PRIMARY KEY,
            recipe_key text,
            inventory_item_key text,
            child_recipe_key text,
            tenant_id bigint,
            data_source_id bigint,
            ingested_at timestamptz,
            source_recipe_detail_id text,
            source_recipe_id text,
            recipe_ref_type text,
            source_recipe_item_id text,
            recipe_value numeric,
            source_replacement_item_id text,
            channels_validity text,
            component_status text,
            recipe_extra_value numeric,
            source_store_not_valid_for_id text,
            source_store_valid_for_id text,
            applicable_setting text,
            store_tier_id text,
            updated_at timestamptz
        )
    ');

    $connection->statement('
        CREATE TABLE IF NOT EXISTS core.dim_inventory_items (
            inventory_item_key text PRIMARY KEY,
            tenant_id bigint,
            data_source_id bigint,
            ingested_at timestamptz,
            source_inventory_id text,
            inventory_name text,
            inventory_code text,
            sku_number text,
            jde_ref_number text,
            inventory_status text,
            unit_price numeric,
            cost_per_recipe_uom numeric,
            source_category_id text,
            source_subcategory_id text,
            allow_wastage boolean,
            updated_at timestamptz
        )
    ');

    $connection->statement('ALTER TABLE core.dim_products ADD COLUMN IF NOT EXISTS source_product_subcategory text');
    $connection->statement('ALTER TABLE core.dim_products ADD COLUMN IF NOT EXISTS source_product_type text');
    $connection->statement('ALTER TABLE core.dim_products ADD COLUMN IF NOT EXISTS source_product_category text');
    $connection->statement('ALTER TABLE core.dim_products ADD COLUMN IF NOT EXISTS item_class text');
}

function resetRecipeDimFixtures(): void
{
    ensureRecipeDimTables();
    $connection = warehouseConnection();
    $connection->table('core.dim_recipe_components')->delete();
    $connection->table('core.dim_recipes')->delete();
    $connection->table('core.dim_inventory_items')->delete();
    $connection->table('core.dim_products')->delete();
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedDimProduct(int $tenantId, array $overrides = []): void
{
    ensureRecipeDimTables();

    warehouseConnection()->table('core.dim_products')->insert(array_merge([
        'product_key' => 'prod-1',
        'tenant_id' => $tenantId,
        'data_source_id' => 1,
        'ingested_at' => now(),
        'source_product_id' => 'item-a',
        'source_product_code' => 'item-a',
        'source_product_name' => 'Nasi Lemak',
        'product_name' => 'Nasi Lemak',
        'display_name' => 'Nasi Lemak',
        'category_name' => 'Rice',
        'product_status' => 'A',
        'recipe_key' => null,
        'updated_at' => now(),
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedDimRecipe(int $tenantId, array $overrides = []): void
{
    ensureRecipeDimTables();

    warehouseConnection()->table('core.dim_recipes')->insert(array_merge([
        'recipe_key' => 'recipe-1',
        'product_key' => null,
        'tenant_id' => $tenantId,
        'data_source_id' => 1,
        'ingested_at' => now(),
        'source_recipe_id' => '1',
        'recipe_type' => 'product',
        'recipe_code' => 'item-a',
        'recipe_description' => 'Nasi Lemak Recipe',
        'recipe_status' => 'A',
        'updated_at' => now(),
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedDimRecipeComponent(int $tenantId, array $overrides = []): void
{
    ensureRecipeDimTables();

    warehouseConnection()->table('core.dim_recipe_components')->insert(array_merge([
        'recipe_component_key' => 'comp-1',
        'recipe_key' => 'recipe-1',
        'inventory_item_key' => null,
        'child_recipe_key' => null,
        'tenant_id' => $tenantId,
        'data_source_id' => 1,
        'ingested_at' => now(),
        'source_recipe_detail_id' => '1',
        'source_recipe_id' => '1',
        'recipe_ref_type' => 'INVENTORY',
        'source_recipe_item_id' => '10',
        'recipe_value' => 1,
        'component_status' => 'A',
        'updated_at' => now(),
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function seedDimInventoryItem(int $tenantId, array $overrides = []): void
{
    ensureRecipeDimTables();

    warehouseConnection()->table('core.dim_inventory_items')->insert(array_merge([
        'inventory_item_key' => 'inv-1',
        'tenant_id' => $tenantId,
        'data_source_id' => 1,
        'ingested_at' => now(),
        'source_inventory_id' => '10',
        'inventory_name' => 'Rice',
        'inventory_code' => 'RICE',
        'sku_number' => 'SKU-RICE',
        'inventory_status' => 'A',
        'unit_price' => 2,
        'cost_per_recipe_uom' => 1.5,
        'updated_at' => now(),
    ], $overrides));
}

/**
 * The outlet columns of a member mart row: an empty outlet is a member no
 * outlet places (never visited, or no order yet).
 *
 * @return array{outlet_id: string, outlet_name: string|null}
 */
function memberMartOutlet(string $outletId): array
{
    return ['outlet_id' => $outletId, 'outlet_name' => $outletId === '' ? null : ucwords(str_replace('-', ' ', $outletId))];
}

/**
 * @param  list<array{business_date: string, outlet_id?: string, joined_through?: string, stage?: string, members?: int, usual_monthly_spend?: float|int}>  $rows
 */
function seedDailyMemberStagesRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMemberStagesByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(fn (array $row) => [
        'tenant_id' => $tenantId,
        'business_date' => $row['business_date'],
        ...memberMartOutlet($row['outlet_id'] ?? 'outlet-a'),
        'joined_through' => $row['joined_through'] ?? (($row['outlet_id'] ?? 'outlet-a') === '' ? '' : 'POS'),
        'stage' => $row['stage'] ?? 'active',
        'members' => $row['members'] ?? 1,
        'usual_monthly_spend' => $row['usual_monthly_spend'] ?? 0,
        'refreshed_at' => now(),
    ], $rows));
}

/**
 * @param  list<array{business_date: string, outlet_id?: string, joined_through?: string, new_members?: int}>  $rows
 */
function seedDailyNewMembersRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyNewMembersByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(fn (array $row) => [
        'tenant_id' => $tenantId,
        'business_date' => $row['business_date'],
        ...memberMartOutlet($row['outlet_id'] ?? 'outlet-a'),
        'joined_through' => $row['joined_through'] ?? (($row['outlet_id'] ?? 'outlet-a') === '' ? '' : 'POS'),
        'new_members' => $row['new_members'] ?? 1,
        'refreshed_at' => now(),
    ], $rows));
}

/**
 * @param  list<array{business_date: string, outlet_id?: string, joined_through?: string, members_year_ago?: int, still_active?: int}>  $rows
 */
function seedDailyMemberRetentionRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMemberRetentionByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(fn (array $row) => [
        'tenant_id' => $tenantId,
        'business_date' => $row['business_date'],
        ...memberMartOutlet($row['outlet_id'] ?? 'outlet-a'),
        'joined_through' => $row['joined_through'] ?? 'POS',
        'members_year_ago' => $row['members_year_ago'] ?? 1,
        'still_active' => $row['still_active'] ?? 1,
        'refreshed_at' => now(),
    ], $rows));
}

/**
 * @param  list<array{business_date: string, member_key: string, outlet_id?: string, channel?: string, tier?: string, orders?: int, net_sales?: float|int, points_earned?: int, points_redeemed?: int}>  $rows
 */
function seedDailyMemberOrdersRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyMemberOrdersByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(function (array $row) use ($tenantId) {
        $orders = $row['orders'] ?? 1;
        $channel = $row['channel'] ?? 'pos';

        return [
            'tenant_id' => $tenantId,
            'business_date' => $row['business_date'],
            ...memberMartOutlet($row['outlet_id'] ?? 'outlet-a'),
            'channel' => $channel,
            'channel_display' => martChannelDisplay($channel),
            'tier' => $row['tier'] ?? 'GOLD',
            'member_key' => $row['member_key'],
            'orders' => $orders,
            'net_sales' => $row['net_sales'] ?? $orders * 10,
            'points_earned' => $row['points_earned'] ?? 0,
            'points_redeemed' => $row['points_redeemed'] ?? 0,
            'refreshed_at' => now(),
        ];
    }, $rows));
}

/**
 * @param  list<array{business_date: string, tier?: string, members?: int, points_outstanding?: int}>  $rows
 */
function seedDailyPointsOutstandingRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    DailyPointsOutstandingByTier::inWarehouse(TEST_WAREHOUSE)->insert(array_map(fn (array $row) => [
        'tenant_id' => $tenantId,
        'business_date' => $row['business_date'],
        'tier' => $row['tier'] ?? 'GOLD',
        'members' => $row['members'] ?? 1,
        'points_outstanding' => $row['points_outstanding'] ?? 0,
        'refreshed_at' => now(),
    ], $rows));
}

/**
 * Rows of the hourly payment method mart: seedDailySalesByPaymentMethodRows's
 * columns plus `hour`.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function seedHourlySalesByPaymentMethodRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlySalesByPaymentMethod::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'hour' => $row['hour'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            'payment_method' => $row['payment_method'] ?? 'cash',
            'gross_sales' => $row['gross_sales'] ?? $row['net_sales'],
            'amount_collected' => $row['amount_collected'] ?? $row['net_sales'],
            'total_orders' => $row['total_orders'] ?? 1,
            'net_sales' => $row['net_sales'],
            'avg_order_value' => $row['avg_order_value'] ?? $row['net_sales'],
            'total_discounts' => 0,
            'service_charge_amount' => 0,
            'tax_amount' => 0,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}

/**
 * Rows of the hourly cancellations mart: seedDailyOrderCancellationsRows's
 * columns plus `hour`.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function seedHourlyOrderCancellationsRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlyOrderCancellationsByOutlet::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        function (array $row) use ($tenantId) {
            return [
                'business_date' => $row['business_date'],
                'hour' => $row['hour'],
                'tenant_id' => $tenantId,
                'outlet_id' => $row['outlet_id'],
                'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
                'order_status' => $row['order_status'],
                ...martDimensionColumns($row),
                'cancel_refund_amount' => $row['cancel_refund_amount'],
                'cancel_refund_orders' => $row['cancel_refund_orders'] ?? 1,
                'refreshed_at' => now(),
            ];
        },
        $rows,
    ));
}

/**
 * Rows of the hourly sub-category mart: seedDailyMenuSubCategoryRows's
 * columns plus `hour`.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function seedHourlyMenuSubCategoryRows(int $tenantId, array $rows): void
{
    ensureAnalyticsMartTables();

    HourlyMenuSubCategory::inWarehouse(TEST_WAREHOUSE)->insert(array_map(
        fn (array $row) => [
            'business_date' => $row['business_date'],
            'hour' => $row['hour'],
            'tenant_id' => $tenantId,
            'outlet_id' => $row['outlet_id'],
            'outlet_name' => $row['outlet_name'] ?? $row['outlet_id'],
            ...martDimensionColumns($row),
            'subcategory' => $row['subcategory'] ?? 'Uncategorized',
            'quantity' => $row['quantity'] ?? 1,
            'gross_amount' => $row['gross_amount'],
            'ideal_food_cost' => $row['ideal_food_cost'] ?? 0,
            'gross_profit' => $row['gross_profit'] ?? $row['gross_amount'],
            'gross_margin_pct' => $row['gross_margin_pct'] ?? 0,
            'ideal_cost_complete' => $row['ideal_cost_complete'] ?? true,
            'refreshed_at' => now(),
        ],
        $rows,
    ));
}
