<?php

namespace App\Campaigns;

use App\Customer\Offers\Offer;

/**
 * A Campaign's, an Automation's or an Automation run's offer (slice 13g, D4, D8): a Voucher, points for a complete
 * profile, or none, kept in its `offer` columns.
 *
 * @property string|null $offer voucher or profile
 * @property int|null $offer_points a profile offer's points
 * @property int|null $offer_days how many days a profile offer is open, from the day it goes out
 */
trait HasOffer
{
    /** The columns that keep the offer, with the Voucher's. */
    public const array OFFER_COLUMNS = ['offer', 'voucher_id', 'offer_points', 'offer_days'];

    public function toOffer(): ?Offer
    {
        /** @var array{offer: string|null, voucher_id: int|null, offer_points: int|null, offer_days: int|null} $columns */
        $columns = $this->only(self::OFFER_COLUMNS);

        return Offer::fromColumns($columns);
    }

    protected function initializeHasOffer(): void
    {
        $this->mergeCasts([
            'offer_points' => 'integer',
            'offer_days' => 'integer',
        ]);
    }
}
