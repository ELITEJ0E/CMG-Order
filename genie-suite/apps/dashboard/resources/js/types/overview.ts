export type MetricTrend = 'up' | 'down' | 'steady';

export interface MetricCardData {
    id: string;
    label: string;
    value: string;
    tooltip: string;
    trend: MetricTrend;
    trendLabel: string;
}

export interface InsightHero {
    title: string;
    headline: string;
    cta: string;
}

export interface InsightRow {
    id: string;
    title: string;
    description: string;
    icon: string;
    iconClass: string;
    wellClass: string;
}

export interface FilterOption {
    id: string;
    label: string;
}

export interface FilterState {
    outlet: string;
    channel: string;
    period: string;
    month: string;
}

export interface ChannelItem {
    id: string;
    name: string;
    percentage: number;
    amount: string;
}

export interface MenuItemRow {
    rank: number;
    name: string;
    category: string;
    value: string;
    units: string;
}

export interface CustomerSummaryData {
    profiles: number;
    profilesTooltip: string;
    members: number;
    membersTooltip: string;
    memberPercentage: number;
}

export interface CampaignSummaryData {
    active: number;
    vouchersRedeemed: number;
    revenueFromVouchers: string;
}

export interface Brand {
    id: string;
    name: string;
    initial: string;
    active?: boolean;
}

export interface SalesTrendData {
    labels: string[];
    grossSales: number[];
    netSales: number[];
    peakIndex: number;
    peakValue: number;
    campaignLaunchIndex: number;
}

export interface OverviewData {
    pageTitle: string;
    lastUpdated: string;
    dataHealthMessage: string;
    dataHealthCta: string;
    filters: FilterState;
    filterOptions: {
        outlets: FilterOption[];
        channels: FilterOption[];
        periods: FilterOption[];
        months: FilterOption[];
    };
    stickyBadge: string;
    insightHero: InsightHero;
    insightRows: InsightRow[];
    metrics: MetricCardData[];
    salesTrend: SalesTrendData;
    channels: ChannelItem[];
    channelNote: string;
    channelTotalOrders: string;
    menuItems: MenuItemRow[];
    customers: CustomerSummaryData;
    campaigns: CampaignSummaryData;
    brands: Brand[];
    activeBrandId: string;
    userInitials: string;
}
