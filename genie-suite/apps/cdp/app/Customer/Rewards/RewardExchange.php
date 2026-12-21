<?php

namespace App\Customer\Rewards;

use App\Customer\Loyalty\PointEntry;
use App\Customer\Vouchers\MemberVoucher;

/**
 * One exchange of points for a Reward: the `redeem` entry that spent them, and the copy of the Voucher they bought.
 */
final readonly class RewardExchange
{
    public function __construct(
        public PointEntry $entry,
        public Reward $reward,
        public MemberVoucher $copy,
    ) {}
}
