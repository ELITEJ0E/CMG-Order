<?php

declare(strict_types=1);

namespace Genie\Shared\Enums;

/**
 * Payment channels a business can offer at mini program checkout.
 *
 * `value` is stored in the DB (`business_payment_channels.channel`) and sent to
 * the mini program. The owner switches channels on/off in the portal
 * (Settings → Payment Channels); a channel with no saved row uses
 * `defaultEnabled()`. Shared so the portal, API and mini agree on identifiers.
 *
 * Icons are generic (card / bank / wallet / QR / cash) — no brand logos.
 */
enum PaymentChannel: string
{
    case Card = 'card';
    case ApplePay = 'apple_pay';
    case GooglePay = 'google_pay';
    case Fpx = 'fpx';
    case DuitNowQr = 'duitnow_qr';
    case TouchNGo = 'tng_ewallet';
    case GrabPay = 'grabpay';
    case Boost = 'boost';
    case ShopeePay = 'shopeepay';
    case PayAtCounter = 'pay_at_counter';

    public function label(): string
    {
        return match ($this) {
            self::Card => 'Credit / Debit card',
            self::ApplePay => 'Apple Pay',
            self::GooglePay => 'Google Pay',
            self::Fpx => 'Online banking (FPX)',
            self::DuitNowQr => 'DuitNow QR',
            self::TouchNGo => "Touch 'n Go eWallet",
            self::GrabPay => 'GrabPay',
            self::Boost => 'Boost',
            self::ShopeePay => 'ShopeePay',
            self::PayAtCounter => 'Pay at counter',
        };
    }

    /** Short helper text under the name. */
    public function hint(): string
    {
        return match ($this) {
            self::Card => 'Visa, Mastercard, American Express',
            self::ApplePay => 'Pay with Face ID or Touch ID',
            self::GooglePay => 'Pay with your saved Google card',
            self::Fpx => 'All major Malaysian banks',
            self::DuitNowQr => 'Scan with any banking or eWallet app',
            self::TouchNGo => "Pay in the Touch 'n Go eWallet app",
            self::GrabPay => 'Pay in the Grab app',
            self::Boost => 'Pay in the Boost app',
            self::ShopeePay => 'Pay in the Shopee app',
            self::PayAtCounter => 'Pay with cash or card when you collect',
        };
    }

    /** Group key: card | wallet_pay | online_banking | ewallet | counter. */
    public function group(): string
    {
        return match ($this) {
            self::Card => 'card',
            self::ApplePay, self::GooglePay => 'wallet_pay',
            self::Fpx, self::DuitNowQr => 'online_banking',
            self::TouchNGo, self::GrabPay, self::Boost, self::ShopeePay => 'ewallet',
            self::PayAtCounter => 'counter',
        };
    }

    /** Group heading (also the "type" shown on the order confirmation, e.g. "eWallet"). */
    public function groupLabel(): string
    {
        return match ($this->group()) {
            'card' => 'Card',
            'wallet_pay' => 'Mobile wallet',
            'online_banking' => 'Online banking',
            'ewallet' => 'eWallet',
            default => 'Pay later',
        };
    }

    /** Generic icon key the mini program draws: card | phone | bank | qr | wallet | cash. */
    public function icon(): string
    {
        return match ($this) {
            self::Card => 'card',
            self::ApplePay, self::GooglePay => 'phone',
            self::Fpx => 'bank',
            self::DuitNowQr => 'qr',
            self::TouchNGo, self::GrabPay, self::Boost, self::ShopeePay => 'wallet',
            self::PayAtCounter => 'cash',
        };
    }

    /** True when the customer pays now (online); false for pay at counter. */
    public function isOnline(): bool
    {
        return $this !== self::PayAtCounter;
    }

    /** Used when the owner hasn't saved a choice yet: online channels on, pay at counter off. */
    public function defaultEnabled(): bool
    {
        return $this->isOnline();
    }

    /**
     * Channels switched on for a business, in display order.
     *
     * @param  array<string, bool>  $saved  channel value => enabled (missing = default)
     * @return array<int, self>
     */
    public static function enabled(array $saved): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $c) => (bool) ($saved[$c->value] ?? $c->defaultEnabled()),
        ));
    }

    /**
     * Channels a STORE offers: switched on for the business AND not switched off
     * for the store (a store can only narrow the business list; no row = on).
     *
     * @param  array<string, bool>  $businessSaved  channel value => enabled (business)
     * @param  array<string, bool>  $storeSaved     channel value => enabled (store)
     * @return array<int, self>
     */
    public static function enabledForStore(array $businessSaved, array $storeSaved): array
    {
        return array_values(array_filter(
            self::enabled($businessSaved),
            static fn (self $c) => (bool) ($storeSaved[$c->value] ?? true),
        ));
    }

    /**
     * Payload for the API / mini program.
     *
     * @return array{value: string, label: string, hint: string, group: string, group_label: string, icon: string, online: bool}
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label(),
            'hint' => $this->hint(),
            'group' => $this->group(),
            'group_label' => $this->groupLabel(),
            'icon' => $this->icon(),
            'online' => $this->isOnline(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
