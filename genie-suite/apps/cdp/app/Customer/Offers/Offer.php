<?php

namespace App\Customer\Offers;

use InvalidArgumentException;

/**
 * What a Campaign or an Automation offers, and on what terms (slice 13g, D10): a Voucher, points for a complete
 * profile. A profile offer is open for its days, counted from the day it goes out.
 */
final readonly class Offer
{
    private function __construct(
        public OfferKind $kind,
        public ?int $voucherId = null,
        public ?int $points = null,
        public ?int $days = null,
    ) {}

    public static function voucher(int $voucherId): self
    {
        return new self(OfferKind::Voucher, voucherId: $voucherId);
    }

    public static function profile(int $points, int $days): self
    {
        if ($points < 1 || $days < 1) {
            throw new InvalidArgumentException('A profile offer gives points for at least a day.');
        }

        return new self(OfferKind::Profile, points: $points, days: $days);
    }

    /**
     * The offer a Campaign's, an Automation's or a run's columns describe, or null for none.
     *
     * @param  array{offer: string|null, voucher_id: int|null, offer_points: int|null, offer_days: int|null}  $columns
     */
    public static function fromColumns(array $columns): ?self
    {
        return match (OfferKind::tryFrom((string) $columns['offer'])) {
            OfferKind::Voucher => self::voucher((int) $columns['voucher_id']),
            OfferKind::Profile => self::profile((int) $columns['offer_points'], (int) $columns['offer_days']),
            null => null,
        };
    }

    /**
     * The columns that store it on a Campaign, an Automation or a run.
     *
     * @return array{offer: string|null, voucher_id: int|null, offer_points: int|null, offer_days: int|null}
     */
    public static function columns(?self $offer): array
    {
        return [
            'offer' => $offer?->kind->value,
            'voucher_id' => $offer?->voucherId,
            'offer_points' => $offer?->points,
            'offer_days' => $offer?->days,
        ];
    }
}
