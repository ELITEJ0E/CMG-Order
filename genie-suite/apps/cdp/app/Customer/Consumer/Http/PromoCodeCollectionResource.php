<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Vouchers\PromoCodeCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A promo code collected: the copy now in the Member's Wallet, and its Voucher as the Wallet lists it.
 *
 * @mixin PromoCodeCollection
 */
final class PromoCodeCollectionResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The copy now in the Member's Wallet: hold its Voucher on an order like any other. */
            'member_voucher_id' => $this->copy->id,
            'collected_at' => $this->copy->issued_at->toIso8601ZuluString(),
            /** The Voucher as the Wallet lists it now, for no order in particular. */
            'voucher' => new WalletVoucherResource($this->entry),
        ];
    }
}
