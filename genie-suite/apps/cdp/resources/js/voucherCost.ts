import { __, formatMoney } from '@/i18n';
import type { VoucherTerms } from '@/types/cdp';
import { dealSet, isLineKind, multiplierText } from '@/vouchers';

/**
 * A Voucher's Estimated Cost before it goes out (CDP prototype v1.1 `voucher-data.js` `estDiscount`, the builder's
 * Summary rail): the most one use can take off, and the most every copy could, each used once.
 *
 * Only an offer whose value per use is known is priced (HITL 106, its default): an amount off, a Cash Voucher, and a
 * percentage off with a most-it-takes-off, at that cap, on the whole bill or on menu items alike. A percentage off with
 * no cap, and bonus points, cost what the order makes them, and the CDP has no average order or menu prices to price
 * one, so their cost per use depends on the order. So do the line-level kinds (Buy 1 Free 1, Buy X Get Y, Free item,
 * Member price, Bundle): v1.1 prices them at menu prices, which the CDP does not have, so the items' prices on the order
 * set them. The Max Total is the total cap times the cost per use; with no
 * total cap, or no cost per use, there is none.
 */
export type VoucherCost = {
    /** The most one use takes off, in sen; null when it depends on the order. */
    perUse: number | null;
    /** What the cost per use is worked out from, e.g. "20% off, capped at RM 10.00". Call during render. */
    basis: string;
    /** `capTotal` copies each used once, in sen; null with no total cap or no cost per use. */
    maxTotal: number | null;
};

type Offer = Pick<VoucherTerms, 'kind' | 'discount_type' | 'amount' | 'percent' | 'max_discount' | 'points_multiplier'> &
    Partial<Pick<VoucherTerms, 'deal_item_ids' | 'get_item_id' | 'buy_qty' | 'get_qty' | 'get_percent' | 'deal_price' | 'min_spend'>>;

const positive = (value: number | null | undefined): value is number => typeof value === 'number' && Number.isFinite(value) && value > 0;

/** The Voucher's Estimated Cost, or null while its offer has no value yet; items by name where `itemNames` has one. Call this during render. */
export function voucherCost(offer: Offer | null, capTotal: number | null, itemNames: Record<string, string> = {}): VoucherCost | null {
    const per = perUse(offer, itemNames);

    if (per === null) {
        return null;
    }

    return { ...per, maxTotal: per.perUse !== null && positive(capTotal) && Number.isInteger(capTotal) ? capTotal * per.perUse : null };
}

function perUse(offer: Offer | null, itemNames: Record<string, string>): Omit<VoucherCost, 'maxTotal'> | null {
    if (offer === null) {
        return null;
    }

    if (isLineKind(offer.kind)) {
        return dealSet(offer) ? { perUse: null, basis: dealBasis(offer, itemNames) } : null;
    }

    if (offer.kind === 'cash') {
        return positive(offer.amount) ? { perUse: offer.amount, basis: __(':amount cash value', { amount: formatMoney(offer.amount, 'MYR') }) } : null;
    }

    if (offer.kind === 'bonus_points') {
        return positive(offer.points_multiplier)
            ? { perUse: null, basis: __(':times points: their worth follows what the order earns.', { times: multiplierText(offer.points_multiplier) }) }
            : null;
    }

    if (offer.discount_type === 'amount') {
        return positive(offer.amount) ? { perUse: offer.amount, basis: __(':amount off', { amount: formatMoney(offer.amount, 'MYR') }) } : null;
    }

    if (offer.discount_type !== 'percent' || !positive(offer.percent) || offer.percent > 100) {
        return null;
    }

    return positive(offer.max_discount)
        ? { perUse: offer.max_discount, basis: __(':percent% off, capped at :max', { percent: offer.percent, max: formatMoney(offer.max_discount, 'MYR') }) }
        : { perUse: null, basis: __(':percent% off with no cap: set the most it takes off to price it.', { percent: offer.percent }) };
}

/** What sets a line-level deal's cost, with no menu prices (HITL 106): the items' prices on the order. */
function dealBasis(offer: Offer, itemNames: Record<string, string>): string {
    const name = (id: string | null | undefined): string => (id ? (itemNames[id] ?? id) : '?');
    const item = name(offer.deal_item_ids?.[0]);

    switch (offer.kind) {
        case 'buy_1_free_1':
            return __('One free :item: its price on the order sets it.', { item });
        case 'buy_x_get_y':
            return offer.get_percent == null
                ? __(':count × :item free: their price on the order sets it.', { count: offer.get_qty ?? 1, item: name(offer.get_item_id) })
                : __(':count × :item at :percent% off: their price on the order sets it.', { count: offer.get_qty ?? 1, item: name(offer.get_item_id), percent: offer.get_percent });
        case 'free_item':
            return __('A free :item: its price on the order sets it.', { item });
        case 'member_price':
            return __(':item at :price: its price on the order sets the saving.', { item, price: formatMoney(offer.deal_price ?? 0, 'MYR') });
        default:
            return __(':items for :price: their prices on the order set the saving.', {
                items: (offer.deal_item_ids ?? []).map(name).join(' + '),
                price: formatMoney(offer.deal_price ?? 0, 'MYR'),
            });
    }
}
