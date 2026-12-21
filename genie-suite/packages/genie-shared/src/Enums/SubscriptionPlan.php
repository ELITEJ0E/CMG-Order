<?php

declare(strict_types=1);

namespace Genie\Shared\Enums;

/**
 * Genie subscription tiers. Shared so api/portal/mini agree on plan identifiers.
 */
enum SubscriptionPlan: string
{
    case Free = 'free';
    case Starter = 'starter';
    case Pro = 'pro';
    case Enterprise = 'enterprise';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Starter => 'Starter',
            self::Pro => 'Pro',
            self::Enterprise => 'Enterprise',
        };
    }

    /**
     * Monthly price in the smallest currency unit (cents).
     */
    public function monthlyPriceCents(): int
    {
        return match ($this) {
            self::Free => 0,
            self::Starter => 1900,
            self::Pro => 4900,
            self::Enterprise => 19900,
        };
    }
}
