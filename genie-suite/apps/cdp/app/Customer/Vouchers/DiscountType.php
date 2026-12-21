<?php

namespace App\Customer\Vouchers;

/**
 * A `discount` Voucher's discount (ADR-041): off the whole bill, or off the lines of its `menu_item_ids` (typed item IDs
 * until Genie POS publishes its menu; no category rules yet). The line-level kinds have none (VoucherKind).
 */
enum DiscountType: string
{
    /** A fixed amount off, e.g. RM5. */
    case Amount = 'amount';

    /** A percentage off, at most `max_discount` when set, e.g. 10% up to RM20. */
    case Percent = 'percent';
}
