<?php

namespace App\Services\Dashboard\Mart;

use App\Models\Core\BatchWatermark;
use App\Models\Core\DimCustomer;
use App\Models\Core\DimHhCustomerSegment;
use App\Models\Core\DimHhLoyaltyReward;
use App\Models\Core\DimHhLoyaltyTier;
use App\Models\Core\DimMenuCombo;
use App\Models\Core\DimMenuComboComponent;
use App\Models\Core\DimOutlet;
use App\Models\Core\DimOutletGeo;
use App\Models\Core\DimPerformanceTarget;
use App\Models\Core\DimProductListPrice;
use App\Models\Core\DimProductModifier;
use App\Models\Marts\CustomerCohort;
use App\Models\Marts\CustomerRfm;
use App\Models\Marts\DailyActiveMembers;
use App\Models\Marts\DailyCampaignPerformanceByOutlet;
use App\Models\Marts\DailyCustomerAcquisition;
use App\Models\Marts\DailyCustomerChurn;
use App\Models\Marts\DailyCustomerVisitsByOutlet;
use App\Models\Marts\DailyFoodCostByOutlet;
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
use App\Models\Marts\DailyMenuPerformance;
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
use App\Models\Marts\MonthlyActiveMembers;
use App\Models\Marts\MonthlyCampaignPerformanceByOutlet;
use App\Models\Marts\MonthlyFoodCostByOutlet;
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

/**
 * The mart catalog: every tenant-scoped analytics table the dashboard reads,
 * with the dimension matrix verified against each dbt model's `unique_key`
 * and final `group by` (which is the grain). This enum is deliberately the
 * single source of truth for "what tables exist and what can filter them" —
 * see MartDescriptor for the shape, and MartScope for how it's enforced.
 *
 * The set of tenant-scoped analytics tables is closed, so this is an enum
 * rather than a class with static factories: a static-factory descriptor
 * would let any caller hand-construct one, reintroducing the hand-rolled
 * scoping this replaces. `match` on an enum is exhaustive, so a new case
 * without a descriptor throws at first touch instead of silently defaulting.
 * Deliberately not backed by `string` — nothing needs to serialise a Mart,
 * and a backed enum invites `Mart::from($request->input(...))`.
 */
enum Mart
{
    case DailySales;
    case MonthlySales;
    case HourlySales;
    case HourlyOrderLifecycle;
    case DailySalesByPaymentMethod;
    case HourlySalesByPaymentMethod;
    case MonthlySalesByPaymentMethod;
    case DailySalesByCustomerSegment;
    case MonthlySalesByCustomerSegment;
    case DailyMenu;
    case MonthlyMenu;
    case HourlyMenu;
    case DailyMenuSubCategory;
    case HourlyMenuSubCategory;
    case MonthlyMenuSubCategory;
    case DailyNewItemPerformance;
    case MonthlyNewItemPerformance;
    case DailyFoodCost;
    case MonthlyFoodCost;
    case DailyCampaign;
    case MonthlyCampaign;
    case DailyCancellations;
    case HourlyCancellations;
    case DailyCustomerVisits;
    case DailyActiveMembers;
    case MonthlyActiveMembers;
    case MonthlyMemberOverview;
    case DailyMemberOverview;
    case DailyMemberActivity;
    case MonthlyMemberMix;
    case DailyMemberChannelBreakdown;
    case MonthlyMemberChannelBreakdown;
    case MemberVisitFrequency;
    case TopMembers;
    case DailyCustomerAcquisition;
    case DailyMembersByRegion;
    case DailyCustomerChurn;
    case CustomerCohorts;
    case CustomerRfm;
    case DailyLoyaltyTiers;
    case MonthlyLoyaltyTiers;
    case DailyLoyaltyPoints;
    case MonthlyLoyaltyPoints;
    case HourlyMemberActivity;
    case DailyMemberStages;
    case DailyNewMembers;
    case DailyMemberRetention;
    case DailyMemberOrders;
    case DailyPointsOutstanding;
    case DailyInventoryItems;
    case DimOutlet;
    case DimOutletGeo;
    case DimCustomers;
    case DimMenuCombos;
    case DimMenuComboComponents;
    case DimProductModifiers;
    case DimProductListPrices;
    case DimPerformanceTargets;
    case DimHhCustomerSegments;
    case DimHhLoyaltyRewards;
    case DimHhLoyaltyTiers;
    case BatchWatermark;

    public function descriptor(): MartDescriptor
    {
        return match ($this) {
            // The sales, payment method, cancellation, order lifecycle and menu
            // marts read their serving views (marts.mart_serving_*): Closed Days
            // from the batch mart plus the Open Days after the Watermark from the
            // speed layer, so they run to the last Sync. A monthly one holds a
            // batch row and a speed row per key for a month still open, so every
            // read sums. The other marts hold Closed Days only (the Watermark).
            self::DailySales => new MartDescriptor(DailySalesByOutlet::class, Grain::Daily, true, true, true),
            self::MonthlySales => new MartDescriptor(MonthlySalesByOutlet::class, Grain::Monthly, true, true, true),
            self::HourlySales => new MartDescriptor(HourlySalesByOutlet::class, Grain::Hourly, true, true, true),

            // One row per Tenant: its last Closed Day (closed_through_date).
            self::BatchWatermark => new MartDescriptor(BatchWatermark::class, Grain::Timeless, false, false, false),

            // Operations prep / queue / serve — same grain as HourlySales; sums +
            // counts for weighted averages (OperationsKpis, OutletOperationsQuery).
            self::HourlyOrderLifecycle => new MartDescriptor(HourlyOrderLifecycleByOutlet::class, Grain::Hourly, true, true, true),

            // Grouped by outlet_id and payment_method only — no channel/order_type
            // columns on this mart (unique_key=['tenant_id','business_date'|'month','outlet_id','payment_method']).
            self::DailySalesByPaymentMethod => new MartDescriptor(DailySalesByPaymentMethod::class, Grain::Daily, true, false, false),
            self::MonthlySalesByPaymentMethod => new MartDescriptor(MonthlySalesByPaymentMethod::class, Grain::Monthly, true, false, false),
            self::HourlySalesByPaymentMethod => new MartDescriptor(HourlySalesByPaymentMethod::class, Grain::Hourly, true, false, false),

            // Grouped by outlet_id and segment only — no channel/order_type
            // columns on this mart (unique_key=['tenant_id','business_date'|'month','outlet_id','segment']).
            self::DailySalesByCustomerSegment => new MartDescriptor(DailySalesByCustomerSegment::class, Grain::Daily, true, false, false),
            self::MonthlySalesByCustomerSegment => new MartDescriptor(MonthlySalesByCustomerSegment::class, Grain::Monthly, true, false, false),

            // Product/outlet grain split by channel and order_type, so menu sales and
            // Ideal Food Cost (and the gross margin built on them) follow the same
            // filters as the sales marts. Recipe unit cost is channel-independent;
            // the split only carries each channel's quantities.
            self::DailyMenu => new MartDescriptor(DailyMenuPerformance::class, Grain::Daily, true, true, true),
            self::MonthlyMenu => new MartDescriptor(MonthlyMenuPerformance::class, Grain::Monthly, true, true, true),
            self::HourlyMenu => new MartDescriptor(HourlyMenuPerformanceByOutlet::class, Grain::Hourly, true, true, true),

            // Grouped by outlet_id, channel, order_type, and subcategory — no
            // product_id/category_name columns on this mart (unique_key=['tenant_id',
            // 'business_date'|'month','outlet_id','channel','order_type','subcategory']).
            // subcategory is dim_products.source_product_subcategory (MK PRODUCT_SUB;
            // HH mst_category child when category_id has parent_id). Blank
            // sub-category buckets as 'Uncategorized'.
            self::DailyMenuSubCategory => new MartDescriptor(DailyMenuSubCategory::class, Grain::Daily, true, true, true),
            self::MonthlyMenuSubCategory => new MartDescriptor(MonthlyMenuSubCategory::class, Grain::Monthly, true, true, true),
            self::HourlyMenuSubCategory => new MartDescriptor(HourlyMenuSubCategory::class, Grain::Hourly, true, true, true),

            // Same product/outlet/channel/order_type grain as DailyMenu/MonthlyMenu,
            // pre-filtered by the dbt model to products whose first_sale_date (proxy
            // launch date — see mart_daily_new_item_performance.sql) falls within 90
            // days of the row's business_date. first_sale_date is product-wide (the
            // same on every channel row) and rides along as a plain (non-grain)
            // column, like product_name/category_name.
            self::DailyNewItemPerformance => new MartDescriptor(DailyNewItemPerformance::class, Grain::Daily, true, true, true),
            self::MonthlyNewItemPerformance => new MartDescriptor(MonthlyNewItemPerformance::class, Grain::Monthly, true, true, true),

            self::DailyFoodCost => new MartDescriptor(DailyFoodCostByOutlet::class, Grain::Daily, true, false, false),
            self::MonthlyFoodCost => new MartDescriptor(MonthlyFoodCostByOutlet::class, Grain::Monthly, true, false, false),

            self::DailyCampaign => new MartDescriptor(DailyCampaignPerformanceByOutlet::class, Grain::Daily, true, true, true),
            self::MonthlyCampaign => new MartDescriptor(MonthlyCampaignPerformanceByOutlet::class, Grain::Monthly, true, true, true),

            self::DailyCancellations => new MartDescriptor(DailyOrderCancellationsByOutlet::class, Grain::Daily, true, true, true),
            self::HourlyCancellations => new MartDescriptor(HourlyOrderCancellationsByOutlet::class, Grain::Hourly, true, true, true),

            self::DailyCustomerVisits => new MartDescriptor(DailyCustomerVisitsByOutlet::class, Grain::Daily, true, true, true),

            // Tenant-level daily active / total members. Headlines are as-of
            // the filter end date; sparkline is the daily trailing-90d series.
            self::DailyActiveMembers => new MartDescriptor(DailyActiveMembers::class, Grain::Daily, false, false, false),

            // No outlet_id column at all — unique_key=['tenant_id','month']. Dropping the
            // outlet filter for this mart is correct, not a bug (ActiveMembersQueryTest
            // pins it: filtering by outlet still returns the tenant-wide totals).
            self::MonthlyActiveMembers => new MartDescriptor(MonthlyActiveMembers::class, Grain::Monthly, false, false, false),

            self::MonthlyMemberOverview => new MartDescriptor(MonthlyMemberOverview::class, Grain::Monthly, false, false, false),

            // Tenant-level additive facts for Overview KPIs on daily/weekly/custom
            // periods — enrolment counts + member receipt spend. Person-metrics
            // (returning, repeat rate, CLV) are computed at query time from
            // MemberVisitFrequency + TopMembers; outlet filter does not slice.
            self::DailyMemberOverview => new MartDescriptor(DailyMemberOverview::class, Grain::Daily, false, false, false),

            // Tenant-level daily member growth split (new/returning by enrollment
            // date) for the Member growth trend panel — no outlet_id column,
            // same shape as DailyActiveMembers.
            self::DailyMemberActivity => new MartDescriptor(DailyMemberActivity::class, Grain::Daily, false, false, false),

            // Monthly sibling of DailyMemberActivity, always read directly (like
            // MonthlySales's year-over-year pivot) rather than via a family, since
            // the New vs returning members panel is monthly-only.
            self::MonthlyMemberMix => new MartDescriptor(MemberMonthlyMix::class, Grain::Monthly, false, false, false),

            // Member-identified orders grouped by channel and outlet — same
            // outlet/channel dimensions as Mart::DailySales so outlet and
            // channel filters apply normally.
            self::DailyMemberChannelBreakdown => new MartDescriptor(DailyMemberChannelBreakdown::class, Grain::Daily, true, true, false),
            self::MonthlyMemberChannelBreakdown => new MartDescriptor(MonthlyMemberChannelBreakdown::class, Grain::Monthly, true, true, false),

            // Member-grain marts, no outlet_id — same tenant-level shape as
            // DailyMemberActivity. MemberVisitFrequency is one row per member
            // per visit day (gap_days/is_returning); TopMembers is one row per
            // member per day with a full-history lifetime snapshot attached
            // (see mart_top_members.sql) — both single-grain, no monthly
            // sibling, like DailyCustomerVisits/DailyCancellations: the panels
            // they power read a date-range window, not a monthly anchor.
            self::MemberVisitFrequency => new MartDescriptor(MemberVisitFrequency::class, Grain::Daily, false, false, false),
            self::TopMembers => new MartDescriptor(TopMember::class, Grain::Daily, false, false, false),

            // Grouped by channel (no outlet_id/order_type) — see
            // mart_daily_customer_acquisition.sql. Always read directly via
            // an explicit DateWindow (like MemberVisitFrequency/TopMembers
            // above), not via a MartFamily: it is Daily grain only, since a
            // date-range read against the daily table answers any period
            // window without needing a monthly-grain sibling.
            self::DailyCustomerAcquisition => new MartDescriptor(DailyCustomerAcquisition::class, Grain::Daily, false, true, false),

            // Grouped by state_code (no outlet_id/channel/order_type) — see
            // mart_daily_members_by_region.sql. Daily grain only, same
            // explicit-DateWindow reasoning as DailyCustomerAcquisition above.
            self::DailyMembersByRegion => new MartDescriptor(DailyMembersByRegion::class, Grain::Daily, false, false, false),

            // Tenant-level daily snapshot (business_date = the day this row was
            // computed, not a visit day) — at_risk_members/churned_members/
            // total_members are point-in-time counts, reactivated_members is a
            // same-day event count. See mart_daily_customer_churn.sql: the
            // counts are read from the latest row, the events summed across a
            // range.
            self::DailyCustomerChurn => new MartDescriptor(DailyCustomerChurn::class, Grain::Daily, false, false, false),

            // Grouped by cohort_month/period_offset, not a date column at all
            // (Grain::Timeless) — cohort analysis is an all-time view, not
            // filtered to the dashboard's selected period. See
            // mart_customer_cohorts.sql for why a too-young cohort has no row
            // for a not-yet-reached offset, rather than a fabricated 0.
            self::CustomerCohorts => new MartDescriptor(CustomerCohort::class, Grain::Timeless, false, false, false),

            // Member-grain, Grain::Timeless (no date column) — a full-table
            // rebuild every run, same shape as CustomerCohorts. No
            // outlet/channel/order_type columns (unique_key=['tenant_id',
            // 'member_key']); see mart_customer_rfm.sql for the recency/
            // frequency NTILE(5) scoring and segment map.
            self::CustomerRfm => new MartDescriptor(CustomerRfm::class, Grain::Timeless, false, false, false),

            // Grouped by tier only (no outlet_id/channel/order_type) — see
            // mart_daily_loyalty_tiers.sql. member_count is enrolled roster as
            // of that day (HH spend overlay); sales stay transacting.
            self::DailyLoyaltyTiers => new MartDescriptor(DailyLoyaltyTiers::class, Grain::Daily, false, false, false),
            self::MonthlyLoyaltyTiers => new MartDescriptor(MonthlyLoyaltyTiers::class, Grain::Monthly, false, false, false),

            // Tenant-level only (no outlet/tier/channel grain) — see
            // fct_loyalty_points.sql for why member/tier resolution isn't
            // attempted at this layer.
            self::DailyLoyaltyPoints => new MartDescriptor(DailyLoyaltyPoints::class, Grain::Daily, false, false, false),
            self::MonthlyLoyaltyPoints => new MartDescriptor(MonthlyLoyaltyPoints::class, Grain::Monthly, false, false, false),

            // Tenant-level, no outlet grain — same shape as DailyMemberActivity.
            // Grain::Hourly filters on business_date like Daily; the `hour`
            // column itself is read directly in the query, not via Grain.
            self::HourlyMemberActivity => new MartDescriptor(HourlyMemberActivity::class, Grain::Hourly, false, false, false),

            // The Members and Rewards marts (step 18, HITL 29), by the outlet
            // that places each member: the visit that started their band, their
            // first order, or the order itself. Stages are a level per day
            // (TrendSeries::snapshots); new members and orders are flows.
            self::DailyMemberStages => new MartDescriptor(DailyMemberStagesByOutlet::class, Grain::Daily, true, false, false),
            self::DailyNewMembers => new MartDescriptor(DailyNewMembersByOutlet::class, Grain::Daily, true, false, false),
            self::DailyMemberRetention => new MartDescriptor(DailyMemberRetentionByOutlet::class, Grain::Daily, true, false, false),
            self::DailyMemberOrders => new MartDescriptor(DailyMemberOrdersByOutlet::class, Grain::Daily, true, false, false),
            // Balances by tier: a member's points are not an outlet's, so the outlet filter does not apply.
            self::DailyPointsOutstanding => new MartDescriptor(DailyPointsOutstandingByTier::class, Grain::Daily, false, false, false),

            // Item-level daily inventory snapshot — has outlet_id (unlike the
            // tenant-level member marts above), no channel/order_type.
            self::DailyInventoryItems => new MartDescriptor(DailyInventoryItems::class, Grain::Daily, true, false, false),

            self::DimOutlet => new MartDescriptor(DimOutlet::class, Grain::Timeless, false, false, false),
            self::DimOutletGeo => new MartDescriptor(DimOutletGeo::class, Grain::Timeless, false, false, false),

            // Current-snapshot dimension, same Grain::Timeless treatment as
            // DimOutlet/DimOutletGeo above — read via MartQuery::builder()
            // for the "points liability by tier" panel (loyalty_points is a
            // balance snapshot, not summable across a date range).
            self::DimCustomers => new MartDescriptor(DimCustomer::class, Grain::Timeless, false, false, false),

            // Combo menu-definitions resolved to their sellable product_id,
            // same Grain::Timeless treatment as DimOutlet/DimOutletGeo/
            // DimCustomers — this is a menu-structure snapshot (bundle_price,
            // combo_type, is_active, slot_count), not a period-grain fact.
            // HH/eios_hh only (see dim_menu_combos.sql); no outlet/channel/
            // order_type columns. Combo figures come from joining this dim's
            // product_ids onto MartFamily::Menu at query time, rather than
            // duplicating quantity/gross_amount/gross_profit here.
            self::DimMenuCombos => new MartDescriptor(DimMenuCombo::class, Grain::Timeless, false, false, false),

            // Default combo slot items — timeless menu-structure snapshot
            // (see dim_menu_combo_components.sql). HH tenants only.
            self::DimMenuComboComponents => new MartDescriptor(DimMenuComboComponent::class, Grain::Timeless, false, false, false),

            // HH modifier assignments and published list prices — timeless
            // menu-structure snapshots (see dim_product_modifiers.sql and
            // dim_product_list_prices.sql). HH tenants only; MK gets zero rows.
            self::DimProductModifiers => new MartDescriptor(DimProductModifier::class, Grain::Timeless, false, false, false),
            self::DimProductListPrices => new MartDescriptor(DimProductListPrice::class, Grain::Timeless, false, false, false),

            // Tenant operating targets from seed_performance_targets —
            // business input, not transaction-derived. Grain::Timeless;
            // target_value is weekly, so a reader prorates it to the selected
            // window.
            self::DimPerformanceTargets => new MartDescriptor(DimPerformanceTarget::class, Grain::Timeless, false, false, false),

            // HH demo customer segment catalog from seed_eios_hh_customer_segments.
            // Grain::Timeless — planning stats are not period-filtered. HH tenants
            // only; MK tenants get zero rows.
            self::DimHhCustomerSegments => new MartDescriptor(DimHhCustomerSegment::class, Grain::Timeless, false, false, false),

            // HH Loyalty Rewards Catalogue from seed_eios_hh_loyalty_rewards.
            // Grain::Timeless — face/cost are programme economics, not
            // period-filtered redemption facts. HH tenants only; MK gets zero rows.
            self::DimHhLoyaltyRewards => new MartDescriptor(DimHhLoyaltyReward::class, Grain::Timeless, false, false, false),

            // HH programme ladder from seed_eios_hh_loyalty_tiers. Grain::Timeless
            // — qualification / earn rate / benefits are programme rules, not
            // period facts. HH tenants only; MK gets zero rows.
            self::DimHhLoyaltyTiers => new MartDescriptor(DimHhLoyaltyTier::class, Grain::Timeless, false, false, false),
        };
    }

    /**
     * The same rows by hour of day, for a day read only up to an hour (a
     * Today period's comparison, DashboardFilters::$periodIsToday): this mart
     * when it is hourly already, null when the mart has no hourly form.
     */
    public function hourly(): ?self
    {
        return match ($this) {
            self::DailySales, self::HourlySales => self::HourlySales,
            self::DailyMenu, self::HourlyMenu => self::HourlyMenu,
            self::DailySalesByPaymentMethod, self::HourlySalesByPaymentMethod => self::HourlySalesByPaymentMethod,
            self::DailyMenuSubCategory, self::HourlyMenuSubCategory => self::HourlyMenuSubCategory,
            self::DailyCancellations, self::HourlyCancellations => self::HourlyCancellations,
            self::HourlyOrderLifecycle => self::HourlyOrderLifecycle,
            self::HourlyMemberActivity => self::HourlyMemberActivity,
            default => null,
        };
    }
}
