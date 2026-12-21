<?php

namespace Genie\Auth\Access;

use InvalidArgumentException;

/**
 * A Genie app staff sign in to. Each one is a Keycloak client whose client roles are this product's roles.
 */
enum Product: string
{
    case Dashboard = 'dashboard';
    case Cdp = 'cdp';

    /**
     * The product this app is, from config('genie-auth.product').
     */
    public static function current(): self
    {
        $value = config('genie-auth.product');

        return self::tryFrom(is_string($value) ? $value : '')
            ?? throw new InvalidArgumentException('Set genie-auth.product to dashboard or cdp.');
    }

    /**
     * The Tenant entitlement that unlocks this product.
     */
    public function entitlement(): string
    {
        return Entitlement::from($this->value)->value;
    }

    /**
     * @return list<Role>
     */
    public function roles(): array
    {
        return array_values(array_filter(Role::cases(), fn (Role $role): bool => $role->product() === $this));
    }

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => 'Analytical Dashboard',
            self::Cdp => 'Customer Data Platform',
        };
    }
}
