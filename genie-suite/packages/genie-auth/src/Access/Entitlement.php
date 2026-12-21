<?php

namespace Genie\Auth\Access;

/**
 * What a Tenant pays for, set on the Tenant's Keycloak Organization and carried to every app in its `entitlements`
 * attribute (ADR-021). Most unlock a Product staff sign in to. Two unlock none: the mobile app is the customer's, so the
 * CDP serves its backend and shows its Vouchers and Rewards only with it (review log, R9); and the POS's staff sign in
 * on its devices with a PIN, never through Keycloak, so the POS backend reads it from the Tenant directory
 * (Tenants\TenantDirectory) before it serves the Tenant.
 */
enum Entitlement: string
{
    case Dashboard = 'dashboard';
    case Cdp = 'cdp';
    case MobileApp = 'mobile_app';
    case Pos = 'pos';

    /**
     * Every entitlement, in catalogue order, so lists and Keycloak attributes read the same everywhere.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $entitlement): string => $entitlement->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => 'Analytical Dashboard',
            self::Cdp => 'Customer Data Platform',
            self::MobileApp => 'Mobile App',
            self::Pos => 'Point of Sale',
        };
    }

    /**
     * The app staff sign in to that this unlocks, or null for the mobile app and the POS.
     */
    public function product(): ?Product
    {
        return Product::tryFrom($this->value);
    }
}
