<?php

namespace App\Services\Dashboard\Mart;

use App\Services\Dashboard\DashboardFilters;

/**
 * The single routing point for "daily mart, or its monthly shortcut" — the
 * decision every *MetricsQuery previously hand-typed as
 * `$filters->usesMonthlyMart() ? $this->monthlyX(...) : $this->x(...)`.
 */
enum MartFamily
{
    case Sales;
    case SalesByPaymentMethod;
    case SalesByCustomerSegment;
    case Menu;
    case MenuSubCategory;
    case MenuNewItems;
    case Campaign;
    case FoodCost;
    case MemberChannelBreakdown;
    case LoyaltyTiers;
    case LoyaltyPoints;

    public function daily(): Mart
    {
        return match ($this) {
            self::Sales => Mart::DailySales,
            self::SalesByPaymentMethod => Mart::DailySalesByPaymentMethod,
            self::SalesByCustomerSegment => Mart::DailySalesByCustomerSegment,
            self::Menu => Mart::DailyMenu,
            self::MenuSubCategory => Mart::DailyMenuSubCategory,
            self::MenuNewItems => Mart::DailyNewItemPerformance,
            self::Campaign => Mart::DailyCampaign,
            self::FoodCost => Mart::DailyFoodCost,
            self::MemberChannelBreakdown => Mart::DailyMemberChannelBreakdown,
            self::LoyaltyTiers => Mart::DailyLoyaltyTiers,
            self::LoyaltyPoints => Mart::DailyLoyaltyPoints,
        };
    }

    public function monthly(): Mart
    {
        return match ($this) {
            self::Sales => Mart::MonthlySales,
            self::SalesByPaymentMethod => Mart::MonthlySalesByPaymentMethod,
            self::SalesByCustomerSegment => Mart::MonthlySalesByCustomerSegment,
            self::Menu => Mart::MonthlyMenu,
            self::MenuSubCategory => Mart::MonthlyMenuSubCategory,
            self::MenuNewItems => Mart::MonthlyNewItemPerformance,
            self::Campaign => Mart::MonthlyCampaign,
            self::FoodCost => Mart::MonthlyFoodCost,
            self::MemberChannelBreakdown => Mart::MonthlyMemberChannelBreakdown,
            self::LoyaltyTiers => Mart::MonthlyLoyaltyTiers,
            self::LoyaltyPoints => Mart::MonthlyLoyaltyPoints,
        };
    }

    public function resolve(DashboardFilters $filters): Mart
    {
        return $filters->usesMonthlyMart() ? $this->monthly() : $this->daily();
    }
}
