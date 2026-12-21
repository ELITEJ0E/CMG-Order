<?php

declare(strict_types=1);

namespace Genie\Shared\Enums;

/**
 * Legal / policy pages a business can publish for its mini program.
 *
 * `value` is stored in the DB (`business_policies.type`); `slug()` is used in
 * URLs (portal settings, API, mini). Shared so all apps agree on identifiers.
 */
enum PolicyType: string
{
    case TermsOfService = 'terms_of_service';
    case PrivacyPolicy = 'privacy_policy';
    case RefundPolicy = 'refund_policy';
    case ShippingPolicy = 'shipping_policy';

    public function label(): string
    {
        return match ($this) {
            self::TermsOfService => 'Terms of Service',
            self::PrivacyPolicy => 'Privacy Policy',
            self::RefundPolicy => 'Refund Policy',
            self::ShippingPolicy => 'Shipping / Delivery Policy',
        };
    }

    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    public static function fromSlug(string $slug): ?self
    {
        return self::tryFrom(str_replace('-', '_', strtolower($slug)));
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
