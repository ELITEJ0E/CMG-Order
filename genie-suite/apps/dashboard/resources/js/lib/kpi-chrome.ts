import {
    IconAward,
    IconBuildingStore,
    IconCash,
    IconChartBar,
    IconClock,
    IconCoins,
    IconGauge,
    IconLeaf,
    IconPackage,
    IconPercentage,
    IconReceipt,
    IconTag,
    IconTrendingUp,
    IconUsers,
} from '@tabler/icons-vue';
import type { FunctionalComponent, SVGAttributes } from 'vue';
import { kpiSentiment, trendStatus } from '@/lib/change-status';
import type { Better } from '@/lib/change-status';
import { compareLine, partialComparisonText } from '@/lib/compare-filter';
import type { Comparison } from '@/lib/compare-filter';
import { formatPreviousValue } from '@/lib/kpi-previous';
import type { DashboardFilterState, KpiSparkData } from '@/types/dashboard';

const KPI_ICON_BY_ID: Record<string, FunctionalComponent<SVGAttributes>> = {
    'total-sales': IconCash,
    'avg-daily': IconCash,
    aov: IconReceipt,
    transactions: IconReceipt,
    'sales-per-customer': IconUsers,
    'cancel-refund': IconTag,
    'net-sales': IconCash,
    orders: IconReceipt,
    'units-sold': IconReceipt,
    'gross-profit': IconCoins,
    'gross-margin': IconPercentage,
    'food-cost': IconLeaf,
    'active-members': IconUsers,
    customers: IconUsers,
    'same-store-growth': IconBuildingStore,
};

const KPI_ICON_BY_LABEL: [RegExp, FunctionalComponent<SVGAttributes>][] = [
    [/waste|food cost|ingredient/i, IconLeaf],
    [/margin|rate|share|%|pp\b|labour|discount rate/i, IconPercentage],
    [/profit|ebitda/i, IconCoins],
    [/order|transaction|basket|bill/i, IconReceipt],
    [/member|customer|guest|reach|loyal/i, IconUsers],
    [/nps|rating|score|health|redemption/i, IconAward],
    [/time|speed|prep|wait|service/i, IconClock],
    [/outlet|store|branch|region/i, IconBuildingStore],
    [/campaign|promo|marketing|attributed|leakage/i, IconTrendingUp],
    [/growth|lift|incremental|trend/i, IconTrendingUp],
    [/stock|inventory|item|menu/i, IconPackage],
    [/refund|cancel|discount/i, IconTag],
    [/sales|revenue|net|spend|cost/i, IconCash],
    [/ops|utilisation|utilization|compliance/i, IconGauge],
];

export function kpiIconFor(
    id: string,
    label: string,
): FunctionalComponent<SVGAttributes> {
    if (KPI_ICON_BY_ID[id]) {
        return KPI_ICON_BY_ID[id];
    }

    for (const [pattern, icon] of KPI_ICON_BY_LABEL) {
        if (pattern.test(label)) {
            return icon;
        }
    }

    return IconChartBar;
}

export interface KpiChromeOptions {
    /** Which way is good; higher when not given. */
    better?: Better;
    /** What the period is compared with: it words the line beside the change. */
    comparison?: Comparison | null;
    /** The Tenant's first day with figures: a comparison from before it is partial. */
    dataFrom?: string | null;
}

export function withKpiChrome<T extends KpiSparkData>(
    spark: T,
    filters: DashboardFilterState,
    options: KpiChromeOptions = {},
): T {
    const { better = 'higher', comparison, dataFrom } = options;

    let result: T = {
        ...spark,
        previousLabel:
            spark.previousLabel ??
            (comparison ? compareLine(comparison) : undefined),
        comparisonHover:
            spark.comparisonHover ??
            (comparison
                ? (partialComparisonText(comparison.compare, dataFrom) ??
                  undefined)
                : undefined),
        sentiment: kpiSentiment(trendStatus(spark.trend, better)),
    };

    if (!result.previousValue) {
        const previousValue = formatPreviousValue(
            result.value,
            result.trend.rawPreviousValue,
        );

        if (previousValue) {
            result = { ...result, previousValue };
        }
    }

    return result;
}
