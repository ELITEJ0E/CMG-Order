<?php

namespace App\Customer\Vouchers;

use App\Campaigns\VoucherCarriers;
use App\Customer\Content\ContentItem;
use App\Customer\Push\PushMessage;
use App\Customer\Rewards\Reward;

/**
 * What names a Voucher, for the changes it would break: Delete Draft removes only a Draft nothing has used or names
 * (VouchersController), and a Voucher goes Direct to Wallet only while nothing that gives Vouchers out names it, as
 * nothing gives a direct one (ADR-049).
 */
final readonly class VoucherReferences
{
    public function __construct(private VoucherCarriers $carriers) {}

    /**
     * Whether anything that gives Vouchers out names it: a Campaign, a draft too, an Automation or an Automation run
     * (VoucherCarriers::name), or a Reward.
     */
    public function givers(int $voucherId): bool
    {
        return $this->carriers->name($voucherId) || Reward::query()->where('voucher_id', $voucherId)->exists();
    }

    /**
     * Whether Delete Draft can remove it: a Draft never issued, to Members or Test Members, that nothing names, a
     * Content item or a push included.
     */
    public function deletable(Voucher $voucher): bool
    {
        return $voucher->status === VoucherStatus::Draft
            && $voucher->first_issued_at === null
            && ! $voucher->issues()->exists()
            && ! MemberVoucher::query()->where('voucher_id', $voucher->id)->exists()
            && ! ContentItem::query()->where('voucher_id', $voucher->id)->exists()
            && ! PushMessage::query()->where('voucher_id', $voucher->id)->exists()
            && ! $this->givers($voucher->id);
    }
}
