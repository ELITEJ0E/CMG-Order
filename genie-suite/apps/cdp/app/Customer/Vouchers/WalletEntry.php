<?php

namespace App\Customer\Vouchers;

use App\Customer\Reservations\Reservation;
use Illuminate\Support\Collection;

/**
 * A Voucher in a Member's Wallet (D11), as it stands for the order the Wallet is listed for: one entry however many
 * copies of it the Member holds (slice 13f, D8), or none for a Direct to Wallet Voucher (ADR-049).
 */
final readonly class WalletEntry
{
    /**
     * @param  int  $copies  the Member's unused copies of it, held ones included; may be 0 for a direct one
     * @param  NotApplicable|null  $notApplicable  why it cannot be held on the order now; null when it can
     * @param  int|null  $discount  in sen, what it would take off the amount due, when that is given and it applies
     * @param  Collection<int, Reservation>  $holds  the orders it is held on now, a copy each
     * @param  bool  $direct  a Direct to Wallet Voucher: every Member it is for has it, and a hold makes their copy
     */
    public function __construct(
        public Voucher $voucher,
        public int $copies,
        public Terms $terms,
        public ?NotApplicable $notApplicable,
        public ?int $discount,
        public Collection $holds,
        public bool $direct = false,
    ) {}
}
