<?php

namespace App\Customer\Rewards;

/**
 * A Reward in a Member's shop: whether they can spend its points now, and how many unused copies of its Voucher they
 * hold, however they got them (slice 13e, D5), how many more times they can exchange it (HITL 45), and whether they
 * are among those who can use its Voucher.
 */
final readonly class ShopReward
{
    public function __construct(
        public Reward $reward,
        public bool $affordable,
        public int $unusedCopies,
        public bool $soldOut = false,
        /** Null for no limit per Member. */
        public ?int $redemptionsLeft = null,
        /** Its Voucher is for some tiers' or Segments' Members, and the Member is not among them (VoucherEligibility). */
        public bool $memberNotEligible = false,
    ) {}
}
