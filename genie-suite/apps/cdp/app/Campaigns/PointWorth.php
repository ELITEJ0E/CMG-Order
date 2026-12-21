<?php

namespace App\Campaigns;

use App\Customer\Loyalty\ProgrammeTerms;

/**
 * What a point an offer gave is worth, in sen: the programme's redemption rate as it is now, as the loyalty analytics
 * value points (slice 13g, D19). Campaign Results and Campaign Performance count points in a Campaign's cost at it.
 */
final readonly class PointWorth
{
    public function __construct(private ProgrammeTerms $terms) {}

    public function sen(): float
    {
        $terms = $this->terms->current();

        return $terms['redemptionUnit'] / max(1, $terms['redemptionPoints']);
    }
}
