<?php

declare(strict_types=1);

namespace Genie\Shared\Payments;

/**
 * Payment gateways (providers) a business or store can connect, and the details
 * each one needs. Portal → Settings → Payment Gateway renders its form from
 * `fields()`; the API reads the same keys when it talks to the provider.
 *
 * Field types:
 *   text     — plain value, shown back in the portal (e.g. Merchant ID)
 *   secret   — stored encrypted, never shown back (only "saved · ends in 1a2b")
 *   textarea — multi-line secret (e.g. a PEM private key), stored encrypted
 *
 * Every provider is also configured with an environment: sandbox | production.
 */
enum PaymentProvider: string
{
    case Fiuu = 'fiuu';
    case RevenueMonster = 'revenue_monster';
    case Ipay88 = 'ipay88';
    case Eghl = 'eghl';
    case Billplz = 'billplz';
    case SenangPay = 'senangpay';
    case Stripe = 'stripe';

    public function label(): string
    {
        return match ($this) {
            self::Fiuu => 'Fiuu',
            self::RevenueMonster => 'Revenue Monster',
            self::Ipay88 => 'iPay88',
            self::Eghl => 'eGHL',
            self::Billplz => 'Billplz',
            self::SenangPay => 'senangPay',
            self::Stripe => 'Stripe',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Fiuu => 'Formerly Razer Merchant Services. Cards, FPX, DuitNow and eWallets.',
            self::RevenueMonster => 'Cards, FPX and Malaysian eWallets incl. TNG, GrabPay, Boost.',
            self::Ipay88 => 'Cards, FPX and eWallets.',
            self::Eghl => 'Cards, FPX and eWallets.',
            self::Billplz => 'FPX online banking and cards.',
            self::SenangPay => 'Cards and FPX for small businesses.',
            self::Stripe => 'Cards, Apple Pay, Google Pay, FPX and GrabPay.',
        };
    }

    /** Where the owner finds these details. */
    public function whereToFind(): string
    {
        return match ($this) {
            self::Fiuu => 'Fiuu Merchant Portal → Transactions / Settings → Merchant Profile.',
            self::RevenueMonster => 'Revenue Monster Merchant Portal → Developer → Applications (client ID / secret, key pair) and Store list (store ID).',
            self::Ipay88 => 'Provided by iPay88 in your merchant onboarding email / iPay88 backend.',
            self::Eghl => 'Provided by eGHL when your merchant account is activated.',
            self::Billplz => 'Billplz → Settings → Keys & Integration; Collection ID from Billing → Collections.',
            self::SenangPay => 'senangPay Dashboard → Settings → Profile (Merchant ID and Secret Key).',
            self::Stripe => 'Stripe Dashboard → Developers → API keys, and Webhooks for the signing secret.',
        };
    }

    /**
     * @return array<int, array{key: string, label: string, type: string, required: bool, placeholder?: string, help?: string}>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Fiuu => [
                ['key' => 'merchant_id', 'label' => 'Merchant ID', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. SB_genie'],
                ['key' => 'verify_key', 'label' => 'Verify key', 'type' => 'secret', 'required' => true],
                ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'help' => 'Used to check payment notifications from Fiuu.'],
            ],
            self::RevenueMonster => [
                ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text', 'required' => true],
                ['key' => 'client_secret', 'label' => 'Client secret', 'type' => 'secret', 'required' => true],
                ['key' => 'private_key', 'label' => 'Private key (PEM)', 'type' => 'textarea', 'required' => true,
                    'placeholder' => "-----BEGIN RSA PRIVATE KEY-----\n…", 'help' => 'The private key of the key pair whose public key you uploaded to Revenue Monster.'],
                ['key' => 'store_id', 'label' => 'Store ID', 'type' => 'text', 'required' => true, 'help' => 'Revenue Monster store that receives the payments.'],
            ],
            self::Ipay88 => [
                ['key' => 'merchant_code', 'label' => 'Merchant code', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. M12345'],
                ['key' => 'merchant_key', 'label' => 'Merchant key', 'type' => 'secret', 'required' => true],
            ],
            self::Eghl => [
                ['key' => 'service_id', 'label' => 'Service ID', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. SIT'],
                ['key' => 'password', 'label' => 'Merchant password', 'type' => 'secret', 'required' => true],
            ],
            self::Billplz => [
                ['key' => 'collection_id', 'label' => 'Collection ID', 'type' => 'text', 'required' => true],
                ['key' => 'api_key', 'label' => 'API secret key', 'type' => 'secret', 'required' => true],
                ['key' => 'x_signature_key', 'label' => 'X Signature key', 'type' => 'secret', 'required' => true, 'help' => 'Used to verify payment callbacks.'],
            ],
            self::SenangPay => [
                ['key' => 'merchant_id', 'label' => 'Merchant ID', 'type' => 'text', 'required' => true],
                ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true],
            ],
            self::Stripe => [
                ['key' => 'publishable_key', 'label' => 'Publishable key', 'type' => 'text', 'required' => true, 'placeholder' => 'pk_live_… or pk_test_…'],
                ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_… or sk_test_…'],
                ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'secret', 'required' => false, 'placeholder' => 'whsec_…'],
            ],
        };
    }

    /** True for fields stored encrypted and never shown back. */
    public static function isSecret(array $field): bool
    {
        return in_array($field['type'], ['secret', 'textarea'], true);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
