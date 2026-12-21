import type { LedgerFilters, LedgerFilterValue, LedgerSort } from '@genie/ui/components/ledger-table';
import { __ } from '@/i18n';
import type { OrderPaymentMethod, OrderStatus } from '@/types/cdp';

/**
 * The ledger tables (All Orders, slice 12d; All Members, slice 15): how their filters and sort read in the URL, which
 * OrderQuery and MemberListQuery read back, and the words the tables show.
 */

/** How each column's filter is written in the URL: `text`, `a,b`, `member,walk_in:id part` or `from..to`. */
export type FilterKinds = Record<string, 'contains' | 'oneOf' | 'member' | 'range'>;

/** All Orders' filters (OrderFilterKind). */
export const ORDER_FILTERS: FilterKinds = {
    order: 'contains',
    date: 'range',
    pointsExpire: 'range',
    dayPart: 'oneOf',
    outlet: 'oneOf',
    channel: 'oneOf',
    orderType: 'oneOf',
    status: 'oneOf',
    payment: 'oneOf',
    tier: 'oneOf',
    capturedOffline: 'oneOf',
    member: 'member',
    items: 'range',
    points: 'range',
    pointsSpent: 'range',
    gross: 'range',
    promotionDiscount: 'range',
    voucherDiscount: 'range',
    serviceCharge: 'range',
    tax: 'range',
    total: 'range',
    refunded: 'range',
    net: 'range',
};

/** A filter as the URL writes it. */
export function writeFilter(kinds: FilterKinds, key: string, value: LedgerFilterValue): string {
    switch (kinds[key]) {
        case 'contains':
            return value.contains ?? '';
        case 'oneOf':
            return (value.oneOf ?? []).join(',');
        case 'member':
            return `${(value.oneOf ?? []).join(',')}${value.contains ? `:${value.contains}` : ''}`;
        default:
            return `${value.from ?? ''}..${value.to ?? ''}`;
    }
}

export function readFilters(kinds: FilterKinds, filter: Record<string, string> | undefined): LedgerFilters {
    const filters: LedgerFilters = {};

    for (const [key, raw] of Object.entries(filter ?? {})) {
        switch (kinds[key]) {
            case 'contains':
                filters[key] = { contains: raw };
                break;
            case 'oneOf':
                filters[key] = { oneOf: raw.split(',').filter((one) => one !== '') };
                break;
            case 'member': {
                const [who, id = ''] = raw.split(/:(.*)/s);
                const oneOf = who.split(',').filter((one) => one === 'member' || one === 'walk_in');
                filters[key] = { ...(oneOf.length > 0 ? { oneOf } : {}), ...(id.trim() ? { contains: id.trim() } : {}) };
                break;
            }
            case 'range': {
                const [from = '', to = ''] = raw.split('..');
                filters[key] = { ...(from ? { from } : {}), ...(to ? { to } : {}) };
                break;
            }
        }
    }

    return filters;
}

export function readSort(sort: string): LedgerSort {
    return { key: sort.replace(/^-/, ''), descending: sort.startsWith('-') };
}

export function writeSort(sort: LedgerSort): string {
    return `${sort.descending ? '-' : ''}${sort.key}`;
}

export function dayPartLabel(part: string): string {
    const labels: Record<string, string> = { breakfast: __('Breakfast'), lunch: __('Lunch'), tea: __('Tea'), dinner: __('Evening'), supper: __('Late night') };

    return labels[part] ?? part;
}

export function orderStatusLabel(status: OrderStatus): string {
    return { completed: __('Completed'), voided: __('Voided'), refunded: __('Refunded'), partly_refunded: __('Partly refunded') }[status];
}

/** App\Customer\Orders\PaymentMethod's methods, in its order. */
export const PAYMENT_METHODS: OrderPaymentMethod[] = ['cash', 'ewallet', 'card', 'cash_voucher', 'duitnow', 'loyalty', 'other'];

export function paymentLabel(method: OrderPaymentMethod): string {
    return {
        cash: __('Cash'),
        ewallet: __('E-wallet'),
        card: __('Card'),
        cash_voucher: __('Cash voucher'),
        duitnow: __('DuitNow'),
        loyalty: __('Loyalty points'),
        other: __('Other'),
    }[method];
}
