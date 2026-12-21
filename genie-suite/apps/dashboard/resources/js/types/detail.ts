import type { MetricId } from '@/data/metrics';
import type {
    ItemMixData,
    MenuItemData,
    MenuQuadrant,
    UnitEconomicsData,
} from '@/types/generated/Menu';
import type { OutletDetailData } from '@/types/generated/Outlets';
import type { MixRowData } from '@/types/generated/Sales';
import type { MetricData } from '@/types/generated/Shared';

/** A menu item's four figures (Item Details, the item slide-in). */
export type ItemMetric =
    | 'unitsSold'
    | 'netSales'
    | 'grossMargin'
    | 'grossProfit';

/** `OutletSummary` on the server: what Outlet Details and its slide-in share. */
export interface OutletSummaryProps {
    outlet: OutletDetailData;
    metrics: Partial<Record<MetricId, MetricData>>;
    channelMix: MixRowData[];
}

/** `MenuItemSummary` on the server: what Item Details and its slide-in share. */
export interface ItemSummaryProps {
    item: MenuItemData;
    metrics: Record<ItemMetric, MetricData>;
    unitEconomics: UnitEconomicsData;
    /** Its net sales by outlet, region, order type, channel and daypart. */
    mix: ItemMixData;
    /** Its Menu Engineering group against the whole menu; null unsold. */
    group: MenuQuadrant | null;
}

/** The shared `preview` prop: the open detail slide-in (`DetailPreviews`). */
export type DetailPreview =
    | ({ kind: 'outlet'; key: string } & OutletSummaryProps)
    | ({ kind: 'item'; key: string } & ItemSummaryProps);
