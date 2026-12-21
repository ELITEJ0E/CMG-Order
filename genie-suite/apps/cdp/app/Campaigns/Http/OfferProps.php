<?php

namespace App\Campaigns\Http;

use App\Customer\Offers\Offer;
use App\Customer\Vouchers\VoucherWallets;
use Genie\Auth\Access\Entitlement;
use Illuminate\Support\Facades\Gate;

/**
 * A Campaign's or an Automation's offer as its pages show it, and the Vouchers its builder can offer (slice 13g, D23).
 */
final readonly class OfferProps
{
    public function __construct(private VoucherWallets $wallets) {}

    /**
     * The offer as pages show it, or null for none.
     *
     * @return array{kind: string, voucher: array{id: int, name: string, kind: string|null, type: string|null}|null, points: int|null, days: int|null, copiesLeft?: int|null}|null
     */
    public function show(?Offer $offer): ?array
    {
        if ($offer === null) {
            return null;
        }

        $voucher = $offer->voucherId === null ? null : $this->wallets->voucher($offer->voucherId);

        return [
            'kind' => $offer->kind->value,
            'voucher' => $offer->voucherId === null ? null : [
                'id' => $offer->voucherId,
                'name' => $voucher['name'] ?? __('Voucher :id', ['id' => $offer->voucherId]),
                // What kind of Voucher, under its name on an Automation's Offer box (`autoFlowHtml`).
                'kind' => $voucher['kind'] ?? null,
                // Its kind as staff name it, under its name in the links row's tip (W12, v1.1 `linkCell`).
                'type' => $voucher['type'] ?? null,
            ],
            'points' => $offer->points,
            'days' => $offer->days,
            // A Voucher's copies left under its cap (ADR-041): a Broadcast to more Members is refused when it sends.
            ...($voucher !== null && $voucher['copiesLeft'] !== null ? ['copiesLeft' => $voucher['copiesLeft']] : []),
        ];
    }

    /**
     * The Vouchers a builder can offer, or null when the Tenant has no mobile app, so it has no Voucher (R9).
     *
     * @param  int|null  $keepVoucherId  the plan's own Voucher, still listed after it has ended so the rest can change
     * @return list<array{id: int, name: string, type: string|null, validity: string|null, validDays: int|null}>|null
     */
    public function vouchers(?int $keepVoucherId = null): ?array
    {
        if (! Gate::allows(Entitlement::MobileApp->value)) {
            return null;
        }

        $vouchers = $this->wallets->issuable();

        if ($keepVoucherId !== null && ! in_array($keepVoucherId, array_column($vouchers, 'id'), true)) {
            $kept = $this->wallets->voucher($keepVoucherId);
            $vouchers[] = ['id' => $keepVoucherId, 'name' => $kept['name'] ?? __('Voucher :id', ['id' => $keepVoucherId]), 'type' => $kept['type'] ?? null, 'validity' => $kept['validity'] ?? null, 'validDays' => $kept['validDays'] ?? null];
        }

        return $vouchers;
    }
}
