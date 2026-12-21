<?php

namespace App\Customer\Push;

use App\Customer\Offers\Offer;
use App\Customer\Offers\OfferKind;

/**
 * Where a push leads (slice 9c, D15): the offer it carries, or the app's home.
 */
final readonly class PushLink
{
    public function __construct(public PushOpens $opens, public ?int $voucherId = null) {}

    public static function to(?Offer $offer): self
    {
        return self::of($offer?->kind, $offer?->voucherId);
    }

    /**
     * Where a push carrying this kind of offer leads; a Voucher's needs its ID, or it leads home.
     */
    public static function of(?OfferKind $kind, ?int $voucherId): self
    {
        return match ($kind) {
            OfferKind::Voucher => $voucherId === null ? new self(PushOpens::Home) : new self(PushOpens::Voucher, $voucherId),
            OfferKind::Profile => new self(PushOpens::Profile),
            null => new self(PushOpens::Home),
        };
    }

    /**
     * The keys the app reads when the push is tapped, all strings as FCM's `data` requires.
     *
     * @return array<string, string>
     */
    public function data(int $tenantId): array
    {
        return array_filter([
            'genie_open' => $this->opens->value,
            'voucher_id' => $this->voucherId === null ? null : (string) $this->voucherId,
            'tenant_id' => (string) $tenantId,
        ], fn (?string $value): bool => $value !== null);
    }
}
