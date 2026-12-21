<?php

namespace App\Customer\Offers;

/**
 * One of a Member's open points offers, as the mobile app lists it (slice 13g, D22).
 */
final readonly class MemberOffer
{
    /**
     * @param  bool  $used  the Member's profile points were earned: nothing more to earn
     */
    public function __construct(
        public OfferIssue $issue,
        public bool $used,
    ) {}
}
