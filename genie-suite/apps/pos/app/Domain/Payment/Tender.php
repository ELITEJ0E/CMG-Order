<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * How a payment was made: the prototype's tenders (`TABS60`). Cash is the only one rounded to 5 sen; card, DuitNow QR
 * and e-wallet pay the exact amount. Card and e-wallet can be taken offline (the Offline tab: the standalone terminal's
 * slip, or the merchant's QR stand); DuitNow QR cannot, as the customer scans a QR the provider makes for the sale.
 */
enum Tender: string
{
    case Cash = 'cash';
    case Card = 'card';
    case DuitNow = 'duitnow';
    case EWallet = 'ewallet';

    public function isCash(): bool
    {
        return $this === self::Cash;
    }

    public function canBeOffline(): bool
    {
        return in_array($this, [self::Card, self::EWallet], true);
    }

    /**
     * Whether the cashier picks who carried the payment from the catalogue's tender options (a card type, an
     * e-wallet). DuitNow QR has none: one national scheme, paid from any bank or e-wallet app. The same set as
     * `canBeOffline()` today, by chance: each means something else.
     */
    public function picksProvider(): bool
    {
        return in_array($this, [self::Card, self::EWallet], true);
    }

    /** @return list<self> the tenders that have tender options, in the catalogue's order (card, then e-wallet) */
    public static function withProviders(): array
    {
        return array_values(array_filter(self::cases(), fn (self $tender) => $tender->picksProvider()));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $tender) => $tender->value, self::cases());
    }
}
