import type { Component } from 'vue';
import LiveUpdatesCard from '@/components/dashboard/LiveUpdatesCard.vue';
import MoversCard from '@/components/dashboard/MoversCard.vue';
import OutletRankingCard from '@/components/dashboard/OutletRankingCard.vue';
import TodaysBrief from '@/components/dashboard/TodaysBrief.vue';
import NewOutletsCard from '@/components/growth/NewOutletsCard.vue';
import NewOutletsPanel from '@/components/growth/NewOutletsPanel.vue';
import OutletGroupPanel from '@/components/growth/OutletGroupPanel.vue';
import SameStoreTrendPanel from '@/components/growth/SameStoreTrendPanel.vue';
import SinceOpeningPanel from '@/components/growth/SinceOpeningPanel.vue';
import MeasureBreakdownPanel from '@/components/measure/MeasureBreakdownPanel.vue';
import type { BreakdownDimension } from '@/components/measure/MeasureBreakdownPanel.vue';
import MeasureHoursPanel from '@/components/measure/MeasureHoursPanel.vue';
import MeasureTrendPanel from '@/components/measure/MeasureTrendPanel.vue';
import MonthlyTrendPanel from '@/components/measure/MonthlyTrendPanel.vue';
import AcquisitionFunnel from '@/components/members/AcquisitionFunnel.vue';
import RecencyDistributionPanel from '@/components/members/RecencyDistributionPanel.vue';
import RetentionBreakdownPanel from '@/components/members/RetentionBreakdownPanel.vue';
import AllItemsPanel from '@/components/menu/AllItemsPanel.vue';
import MenuEngineeringPanel from '@/components/menu/MenuEngineeringPanel.vue';
import TopItemsShareBreakdownPanel from '@/components/menu/TopItemsShareBreakdownPanel.vue';
import MixCard from '@/components/mix/MixCard.vue';
import MixSegmentsPanel from '@/components/mix/MixSegmentsPanel.vue';
import MixSharePanel from '@/components/mix/MixSharePanel.vue';
import MixSpreadPanel from '@/components/mix/MixSpreadPanel.vue';
import OutletsByMeasurePanel from '@/components/operations/OutletsByMeasurePanel.vue';
import AllOutletsPanel from '@/components/outlets/AllOutletsPanel.vue';
import MetricCard from '@/components/page/MetricCard.vue';
import type { TileSize } from '@/components/page/tile-size';
import MembersByTierPanel from '@/components/rewards/MembersByTierPanel.vue';
import RewardBreakdownPanel from '@/components/rewards/RewardBreakdownPanel.vue';
import type {
    RewardBreakdowns,
    RewardMeasureId,
} from '@/components/rewards/RewardBreakdownPanel.vue';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { memberNote, operationsNote, rewardNote } from '@/lib/kpi-notes';
import { measurePath } from '@/lib/measure-page';
import type { MixLens } from '@/lib/mix';
import { newOutletPerformance } from '@/routes/outlets';
import type { DashboardFilterState } from '@/types/dashboard';
import type {
    DailyBriefData,
    DailyBriefDemoData,
} from '@/types/generated/Brief';
import type {
    CardDefinitionData,
    CardId,
    HoursCardData,
    KpiCardData,
    MonthlyTrendCardData,
    SameStoreTrendCardData,
    TrendCardData,
} from '@/types/generated/Cards';
import type {
    FunnelStageData,
    MemberNotesData,
    RecencyBandData,
} from '@/types/generated/Members';
import type {
    MenuEngineeringData,
    MenuLedgerRowData,
    MenuMoverRowData,
    MenuQuadrant,
    TopItemRowData,
    TopItemsOutletRowData,
} from '@/types/generated/Menu';
import type {
    NewOutletRowData,
    NewOutletsSummaryData,
    OutletGroupRowData,
    OutletOperationsRowData,
    OutletRankingData,
    OutletSalesRowData,
} from '@/types/generated/Outlets';
import type { RewardNotesData, TierRowData } from '@/types/generated/Rewards';
import type {
    LiveTradingData,
    MixRowData,
    MixSegmentRowData,
    MixSpreadRowData,
} from '@/types/generated/Sales';
import type { MeasureBreakdownRowData } from '@/types/generated/Shared';

/**
 * How My Dashboard draws each card in the Add Cards library
 * (card-registry.md, Frontend): its component, the props it takes from the
 * card's figures, and the skeleton it shows while they load. The page
 * (`pages/Dashboard/DashboardView.vue`) draws its layout through this map,
 * each card in a `DeferredTile`; a card with no entry here is not drawn.
 *
 * The Cards track owns this file: a family's entries come in the commit
 * that builds its adapter and turns its cards `available`.
 */

/** What a card's props are built from, besides its figures. */
export interface CardContext {
    /**
     * The filters the figures were loaded under (`DeferredTile`'s), so a
     * card still showing the last figures labels them as they were.
     */
    filters: DashboardFilterState;
    /** A path with the page's filters (`useDashboardFilters().href`). */
    href: (path: string) => string;
    /** Today's Brief's demo controls; null unless the demo is on. */
    briefDemo: DailyBriefDemoData | null;
}

/** One card's drawing, over figures of type `T` (its adapter's Data). */
export interface CardEntry<T = unknown> {
    component: Component;
    /** The component's props from the card's figures. */
    props(value: T, context: CardContext): Record<string, unknown>;
    /** `CardSkeleton`'s kind; a panel takes the card's title. */
    skeleton: 'live' | 'kpi' | 'panel';
}

/**
 * A card's tile in the grid, from its definition: Today cards a band, KPI
 * cards one cell, a chart or table two columns (four when wide) by its rows.
 */
export function tileSize(card: CardDefinitionData): TileSize {
    switch (card.kind) {
        case 'today':
            return 'band';
        case 'kpi':
            return 'kpi';
        default:
            // A wide card is drawn 4 × 2 for now: the first wide one-row card
            // (B2) brings a 4 × 1 size.
            return card.wide ? 'wide' : card.rows === 1 ? 'band' : 'panel';
    }
}

/**
 * A KPI card: the measure's `MetricCard`, opening its measure page, with
 * the line its page words under the change, if any.
 */
function kpi(
    metric: MetricId,
    note?: (card: KpiCardData) => string | undefined,
): CardEntry<KpiCardData> {
    return {
        component: MetricCard,
        props: (card, { filters, href }) => {
            const path = measurePath(metric);

            return {
                id: metric,
                metric: card.metric,
                filters,
                note: note?.(card),
                href: path === undefined ? undefined : href(path),
            };
        },
        skeleton: 'kpi',
    };
}

/**
 * A trend card: its measure page's trend panel, the line through the period
 * with the measures it can be set beside (Compare with).
 */
function trend(metric: MetricId): CardEntry<TrendCardData> {
    return {
        component: MeasureTrendPanel,
        props: (card, { filters }) => ({
            id: metric,
            metric: card.metric,
            filters,
            compare: card.compare,
        }),
        skeleton: 'panel',
    };
}

/** An Operations time's trend card: the time through the day, by hour. */
function hours(metric: MetricId): CardEntry<HoursCardData> {
    return {
        component: MeasureHoursPanel,
        props: (card) => ({
            id: metric,
            metric: card.metric,
            hours: { byHour: card.byHour, byWeekdayHour: card.byWeekdayHour },
        }),
        skeleton: 'panel',
    };
}

/** A measure's rows on each of its page's tabs, keyed by dimension. */
type Breakdowns = Partial<
    Record<BreakdownDimension, MeasureBreakdownRowData[]>
>;

/**
 * A breakdown card: its measure page's breakdown panel. `shareOf` and
 * `periods` are its page's (Operations and Menu word the share; Members
 * show the periods with no share).
 */
function breakdown(
    metric: MetricId,
    options: { shareOf?: () => string; periods?: boolean } = {},
): CardEntry<Breakdowns> {
    return {
        component: MeasureBreakdownPanel,
        props: (breakdowns) => ({
            id: metric,
            breakdowns,
            shareOf: options.shareOf?.(),
            periods: options.periods,
        }),
        skeleton: 'panel',
    };
}

/** A Rewards breakdown card: the measure by outlet or by tier. */
function rewardBreakdown(
    measure: RewardMeasureId,
): CardEntry<RewardBreakdowns> {
    return {
        component: RewardBreakdownPanel,
        props: (breakdowns) => ({ measure, breakdowns }),
        skeleton: 'panel',
    };
}

/** A mix on Sales: net sales by the lens's segments, opening its page. */
function mix(lens: MixLens): CardEntry<MixRowData[]> {
    return {
        component: MixCard,
        props: (rows) => ({ lens, rows }),
        skeleton: 'panel',
    };
}

/** A mix page's segments table. */
function mixSegments(lens: MixLens): CardEntry<MixSegmentRowData[]> {
    return {
        component: MixSegmentsPanel,
        props: (segments) => ({ lens, segments }),
        skeleton: 'panel',
    };
}

/** A mix page's segments' shares through the period. */
function mixShare(lens: MixLens): CardEntry<MixSegmentRowData[]> {
    return {
        component: MixSharePanel,
        props: (segments) => ({ lens, segments }),
        skeleton: 'panel',
    };
}

/** A mix page's split by outlet or region. */
function mixSpread(lens: MixLens): CardEntry<{
    segments: MixSegmentRowData[];
    byOutlet: MixSpreadRowData[];
    byRegion: MixSpreadRowData[];
}> {
    return {
        component: MixSpreadPanel,
        props: (page) => ({
            lens,
            segments: page.segments,
            byOutlet: page.byOutlet,
            byRegion: page.byRegion,
        }),
        skeleton: 'panel',
    };
}

/** Operations' KPI cards, each naming the outlet behind its figure. */
function operations(
    cards: [CardId, MetricId][],
): Partial<Record<CardId, CardEntry>> {
    return Object.fromEntries(
        cards.map(([card, metric]) => [
            card,
            kpi(metric, ({ metric: figure }) => operationsNote(metric, figure)),
        ]),
    );
}

/** Rewards' KPI cards with a note: Reward Cost and Points Outstanding. */
function rewards(
    cards: [CardId, MetricId][],
): Partial<Record<CardId, CardEntry>> {
    return Object.fromEntries(
        cards.map(([card, metric]) => [
            card,
            kpi(metric, ({ metric: figure, notes }) =>
                rewardNote(metric, figure, notes as RewardNotesData | null),
            ),
        ]),
    );
}

export const cardComponents: Partial<Record<CardId, CardEntry>> = {
    'today.brief': {
        component: TodaysBrief,
        props: (brief: DailyBriefData | null, { briefDemo }) => ({
            brief,
            demo: briefDemo,
        }),
        skeleton: 'panel',
    },
    'today.live-updates': {
        component: LiveUpdatesCard,
        props: (live: LiveTradingData) => ({ live }),
        skeleton: 'live',
    },
    'sales.net-sales': kpi('netSales'),
    'sales.gross-profit': kpi('grossProfit'),
    'sales.orders': kpi('orders'),
    'sales.aov': kpi('aov'),
    ...operations([
        ['operations.prep-time', 'prepTime'],
        ['operations.serve-time', 'serveTime'],
        ['operations.delivery-time', 'deliveryTime'],
        ['operations.fulfillment-rate', 'fulfillmentRate'],
        ['operations.cancellation-rate', 'cancellationRate'],
        ['operations.refund-rate', 'refundRate'],
    ]),
    'outlets.same-store-growth': kpi('sameStoreGrowth'),
    'outlets.sales-per-outlet': kpi('salesPerOutlet'),
    'outlets.new-outlet-performance': {
        component: NewOutletsCard,
        props: (summary: NewOutletsSummaryData, { href }) => ({
            count: summary.count,
            vsMaturePct: summary.vsMaturePct,
            href: href(newOutletPerformance.url()),
        }),
        skeleton: 'kpi',
    },
    'outlets.ranking': {
        component: OutletRankingCard,
        props: (
            ranking: Record<
                'sameStoreGrowth' | 'netSalesChange' | 'grossMargin',
                OutletRankingData
            >,
        ) => ({ ranking }),
        skeleton: 'panel',
    },
    'menu.food-cost': kpi('foodCost'),
    'menu.average-selling-price': kpi('avgSellingPrice'),
    'menu.units-sold': kpi('unitsSold'),
    'menu.top-10-items-share': kpi('topItemsShare'),
    'members.active-members': kpi('activeMembers', (card) =>
        memberNote('activeMembers', card.notes as MemberNotesData | null),
    ),
    'members.new-members': kpi('newMembers'),
    'members.member-retention-rate': kpi('memberRetentionRate'),
    'members.members-at-risk': kpi('membersAtRisk'),
    'rewards.member-sales-share': kpi('memberSalesShare'),
    'rewards.member-vs-non-member-order-value': kpi('memberAovUplift'),
    ...rewards([
        ['rewards.reward-cost', 'rewardCost'],
        ['rewards.points-outstanding', 'pointsOutstanding'],
    ]),
    'sales.net-sales.trend': trend('netSales'),
    'sales.gross-profit.trend': trend('grossProfit'),
    'sales.orders.trend': trend('orders'),
    'sales.aov.trend': trend('aov'),
    'operations.prep-time.trend': hours('prepTime'),
    'operations.serve-time.trend': hours('serveTime'),
    'operations.delivery-time.trend': hours('deliveryTime'),
    'operations.fulfillment-rate.trend': trend('fulfillmentRate'),
    'operations.cancellation-rate.trend': trend('cancellationRate'),
    'operations.refund-rate.trend': trend('refundRate'),
    'outlets.same-store-growth.trend': {
        component: SameStoreTrendPanel,
        // No interval dropdown: a pick reloads the page's own query.
        props: (card: SameStoreTrendCardData, { filters }) => ({
            metric: card.metric,
            net: card.net,
            intervals: [],
            outletsCounted: card.outletsCounted,
            outletsSelling: card.outletsSelling,
            filters,
        }),
        skeleton: 'panel',
    },
    'outlets.sales-per-outlet.trend': trend('salesPerOutlet'),
    'menu.food-cost.trend': trend('foodCost'),
    'menu.average-selling-price.trend': trend('avgSellingPrice'),
    'menu.units-sold.trend': trend('unitsSold'),
    'menu.top-10-items-share.trend': trend('topItemsShare'),
    'members.active-members.trend': trend('activeMembers'),
    'members.new-members.trend': trend('newMembers'),
    'members.member-retention-rate.trend': trend('memberRetentionRate'),
    'rewards.member-sales-share.trend': trend('memberSalesShare'),
    'rewards.member-vs-non-member-order-value.trend': {
        component: MonthlyTrendPanel,
        props: (card: MonthlyTrendCardData) => ({
            id: 'memberAovUplift',
            metric: card.metric,
            months: card.months,
        }),
        skeleton: 'panel',
    },
    'rewards.reward-cost.trend': trend('rewardCost'),
    'rewards.liability-against-member-sales': {
        component: MonthlyTrendPanel,
        props: (card: MonthlyTrendCardData) => ({
            id: 'pointsOutstanding',
            metric: card.metric,
            months: card.months,
            title: __('Liability Against Member Sales'),
        }),
        skeleton: 'panel',
    },
    'sales.net-sales.breakdown': breakdown('netSales'),
    'sales.gross-profit.breakdown': breakdown('grossProfit'),
    'sales.orders.breakdown': breakdown('orders'),
    'sales.aov.breakdown': breakdown('aov'),
    'operations.prep-time.breakdown': breakdown('prepTime', {
        shareOf: () => __('Share of Orders'),
    }),
    'operations.serve-time.breakdown': breakdown('serveTime', {
        shareOf: () => __('Share of Orders'),
    }),
    'operations.delivery-time.breakdown': breakdown('deliveryTime', {
        shareOf: () => __('Share of Delivery Orders'),
    }),
    'operations.fulfillment-rate.breakdown': breakdown('fulfillmentRate', {
        shareOf: () => __('Share of Orders'),
    }),
    'operations.cancellation-rate.breakdown': breakdown('cancellationRate', {
        shareOf: () => __('Share of Orders'),
    }),
    'operations.refund-rate.breakdown': breakdown('refundRate', {
        shareOf: () => __('Share of Orders'),
    }),
    'outlets.same-store-growth.breakdown': {
        component: OutletGroupPanel,
        props: (rows: OutletGroupRowData[]) => ({
            title: __('Same-Store Growth Breakdown'),
            rows,
            outletsLabel: __('Outlets Counted'),
            rankedBy: 'change',
        }),
        skeleton: 'panel',
    },
    'outlets.sales-per-outlet.breakdown': {
        component: OutletGroupPanel,
        props: (rows: OutletGroupRowData[]) => ({
            title: __('Sales per Outlet Breakdown'),
            rows,
            outletsLabel: __('Outlets'),
            rankedBy: 'current',
        }),
        skeleton: 'panel',
    },
    'menu.food-cost.breakdown': breakdown('foodCost', {
        shareOf: () => __('Share of Net Sales'),
    }),
    'menu.average-selling-price.breakdown': breakdown('avgSellingPrice', {
        shareOf: () => __('Share of Units'),
    }),
    'menu.top-10-items-share.breakdown': {
        component: TopItemsShareBreakdownPanel,
        props: (top: {
            items: TopItemRowData[];
            outlets: TopItemsOutletRowData[];
        }) => ({ items: top.items, outlets: top.outlets }),
        skeleton: 'panel',
    },
    'members.active-members.breakdown': breakdown('activeMembers', {
        periods: true,
    }),
    'members.new-members.breakdown': breakdown('newMembers', {
        periods: true,
    }),
    'members.member-retention-rate.breakdown': {
        component: RetentionBreakdownPanel,
        props: (breakdowns) => ({ breakdowns }),
        skeleton: 'panel',
    },
    'rewards.member-sales-share.breakdown': rewardBreakdown('memberSalesShare'),
    'rewards.member-vs-non-member-order-value.breakdown':
        rewardBreakdown('memberAovUplift'),
    'rewards.reward-cost.breakdown': rewardBreakdown('rewardCost'),
    'rewards.points-outstanding.breakdown':
        rewardBreakdown('pointsOutstanding'),
    'menu.movers': {
        component: MoversCard,
        props: (movers: Record<'rising' | 'falling', MenuMoverRowData[]>) => ({
            movers,
        }),
        skeleton: 'panel',
    },
    'sales.channel-mix': mix('channel'),
    'sales.order-type-mix': mix('order-type'),
    'sales.daypart-mix': mix('daypart'),
    'sales.payment-method-mix': mix('payment-method'),
    'sales.channels': mixSegments('channel'),
    'sales.channels.share-over-time': mixShare('channel'),
    'sales.channels.by-outlet': mixSpread('channel'),
    'sales.order-types': mixSegments('order-type'),
    'sales.order-types.share-over-time': mixShare('order-type'),
    'sales.order-types.by-outlet': mixSpread('order-type'),
    'sales.dayparts': mixSegments('daypart'),
    'sales.dayparts.share-over-time': mixShare('daypart'),
    'sales.dayparts.by-outlet': mixSpread('daypart'),
    'sales.payment-methods': mixSegments('payment-method'),
    'sales.payment-methods.share-over-time': mixShare('payment-method'),
    'sales.payment-methods.by-outlet': mixSpread('payment-method'),
    'operations.outlets-by-time': {
        component: OutletsByMeasurePanel,
        props: (outlets: OutletOperationsRowData[]) => ({
            table: 'time',
            outlets,
        }),
        skeleton: 'panel',
    },
    'operations.outlets-by-rate': {
        component: OutletsByMeasurePanel,
        props: (outlets: OutletOperationsRowData[]) => ({
            table: 'rate',
            outlets,
        }),
        skeleton: 'panel',
    },
    'outlets.all': {
        component: AllOutletsPanel,
        props: (outlets: {
            sales: OutletSalesRowData[];
            operations: OutletOperationsRowData[];
        }) => ({ sales: outlets.sales, operations: outlets.operations }),
        skeleton: 'panel',
    },
    'outlets.new-outlets': {
        component: NewOutletsPanel,
        props: (outlets: NewOutletRowData[]) => ({ outlets }),
        skeleton: 'panel',
    },
    'menu.items': {
        component: AllItemsPanel,
        props: (menu: {
            items: MenuLedgerRowData[];
            categories: MenuLedgerRowData[];
            subcategories: MenuLedgerRowData[];
            groups: Partial<Record<string, MenuQuadrant>>;
        }) => ({
            items: menu.items,
            categories: menu.categories,
            subcategories: menu.subcategories,
            groups: menu.groups,
        }),
        skeleton: 'panel',
    },
    'members.recency-distribution': {
        component: RecencyDistributionPanel,
        props: (bands: RecencyBandData[]) => ({ bands }),
        skeleton: 'panel',
    },
    'rewards.members-by-tier': {
        component: MembersByTierPanel,
        props: (tiers: TierRowData[]) => ({ tiers }),
        skeleton: 'panel',
    },
    'outlets.sales-since-opening': {
        component: SinceOpeningPanel,
        props: (growth: {
            outlets: NewOutletRowData[];
            matureCount: number;
            maturePerWeek: number | null;
        }) => growth,
        skeleton: 'panel',
    },
    'menu.engineering': {
        component: MenuEngineeringPanel,
        props: (engineering: MenuEngineeringData) => ({
            engineering,
            plotOnly: true,
        }),
        skeleton: 'panel',
    },
    'members.acquisition-funnel': {
        component: AcquisitionFunnel,
        props: (stages: FunnelStageData[]) => ({ stages }),
        skeleton: 'panel',
    },
};
