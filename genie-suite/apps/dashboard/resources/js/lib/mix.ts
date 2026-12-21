import type { MixRow } from '@/components/page/MixBarList.vue';
import { mix } from '@/routes/sales';
import type { MixRowData } from '@/types/generated/Sales';

/** A net sales mix from the backend as bar-list rows. */
export function netSalesMixRows(
    rows: MixRowData[] | null | undefined,
): MixRow[] {
    return (rows ?? []).map((row) => ({
        key: row.key,
        label: row.label,
        value: row.netSales,
        sharePct: row.sharePct,
    }));
}

/** What a mix splits net sales by (`SalesMixLens`). */
export type MixLens = 'channel' | 'order-type' | 'daypart' | 'payment-method';

/**
 * Each mix's page: its address under /sales, its title, what one segment is
 * called, and what each row names beside its figures (`SalesMixLens::topBy`).
 */
export const MIX_PAGES: Record<
    MixLens,
    { path: string; title: string; segment: string; top: string | null }
> = {
    channel: {
        path: 'channels',
        title: 'Channels',
        segment: 'Channel',
        top: 'Busiest Daypart',
    },
    'order-type': {
        path: 'order-types',
        title: 'Order Types',
        segment: 'Order Type',
        top: 'Busiest Daypart',
    },
    daypart: {
        path: 'dayparts',
        title: 'Dayparts',
        segment: 'Daypart',
        top: 'Top Order Type',
    },
    'payment-method': {
        path: 'payment-methods',
        title: 'Payment Methods',
        segment: 'Payment Method',
        top: null,
    },
};

/** The path of the mix's page, without filters. */
export function mixPath(lens: MixLens): string {
    return mix.url(MIX_PAGES[lens].path);
}
