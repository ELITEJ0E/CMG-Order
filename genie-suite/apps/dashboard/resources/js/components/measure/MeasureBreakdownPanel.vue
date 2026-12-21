<script setup lang="ts">
import { computed } from 'vue';
import type { SegmentLabels } from '@/components/measure/BreakdownTablePanel.vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useComparison } from '@/composables/useComparison';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { formatNumber, formatPercent, formatRinggit } from '@/lib/format';
import { formatMeasureFigure } from '@/lib/measure-page';
import { changeCell, metricDefinition } from '@/lib/metrics';
import { index as allItems } from '@/routes/menu/items';
import type { MeasureBreakdownRowData } from '@/types/generated/Shared';

export type BreakdownDimension =
    | 'outlets'
    | 'channels'
    | 'order-types'
    | 'categories'
    | 'items'
    | 'joined-through';

/**
 * A measure page's breakdown (hi-fi v0.1 "Net Sales Breakdown"): the measure
 * split by outlet, channel, order type, category or item. A total (Sales) is
 * numbered, largest first, with a bar behind each name; an average or a rate
 * (Operations, Menu) is worst first, with its share of what it is averaged
 * over and both periods. The average selling price instead ranks by share of
 * units and splits its change into price and mix effects. A member figure
 * shows both periods, by outlet or by the channel members joined through.
 * Outlets and items open their slide-in, categories their page.
 */
const props = defineProps<{
    id: MetricId;
    breakdowns: Partial<Record<BreakdownDimension, MeasureBreakdownRowData[]>>;
    /** Share of what, This Period and Previous Period: "Share of Orders". */
    shareOf?: string;
    /** This Period, Previous Period and Change, with no share (Members). */
    periods?: boolean;
}>();

const DIMENSIONS: Record<BreakdownDimension, SegmentLabels> = {
    outlets: { label: 'Outlets', noun: 'Outlets', column: 'Outlet' },
    channels: { label: 'Channels', noun: 'Channels', column: 'Channel' },
    'order-types': {
        label: 'Order Types',
        noun: 'Order Types',
        column: 'Order Type',
    },
    categories: { label: 'Categories', noun: 'Categories', column: 'Category' },
    items: { label: 'Items', noun: 'Items', column: 'Item' },
    'joined-through': {
        label: 'Joined Through',
        noun: 'Channels',
        column: 'Channel',
    },
};

const definition = computed(() => metricDefinition(props.id));

const dimensions = computed(
    () => Object.keys(props.breakdowns) as BreakdownDimension[],
);

const view = useRememberedState<{ dimension: BreakdownDimension }>(
    { dimension: dimensions.value[0] ?? 'outlets' },
    `measure-breakdown:${props.id}`,
);
const dimension = computed(() =>
    dimensions.value.includes(view.dimension)
        ? view.dimension
        : (dimensions.value[0] ?? 'outlets'),
);

const rows = computed(() => props.breakdowns[dimension.value] ?? []);

const { href } = useDashboardFilters();
const { previewHref } = useDetailPreview();

function rowHref(row: MeasureBreakdownRowData): string | undefined {
    if (dimension.value === 'outlets') {
        return previewHref({ kind: 'outlet', key: row.key }, row.name);
    }

    if (dimension.value === 'items') {
        return previewHref({ kind: 'item', key: row.key }, row.name);
    }

    if (dimension.value === 'categories') {
        return href(allItems.url({ query: { q: row.key } }));
    }

    return undefined;
}

/** A price or mix effect, signed, to the sen: +RM 0.12. */
function formatEffect(value: number | null): string {
    if (value === null) {
        return formatRinggit(null);
    }

    const sen = Math.round(value * 100) / 100;
    const sign = sen > 0 ? '+' : sen < 0 ? '−' : '';

    return `${sign}RM ${formatNumber(Math.abs(sen), 2)}`;
}

/** The average selling price splits its change into these, not a change. */
const splitsPriceAndMix = computed(() => props.id === 'avgSellingPrice');

/**
 * Largest first; worst first for an average or a rate; the most units first
 * for a price.
 */
const rankedBy = computed(() =>
    splitsPriceAndMix.value
        ? { key: 'share', direction: 'desc' as const }
        : {
              key: 'value',
              direction:
                  props.shareOf && definition.value.better === 'higher'
                      ? ('asc' as const)
                      : ('desc' as const),
          },
);

const { column } = useComparison();

const columns = computed<FigureColumn<MeasureBreakdownRowData>[]>(() => {
    const label = __(definition.value.label);
    const figure: FigureColumn<MeasureBreakdownRowData> = {
        key: 'value',
        label: props.id === 'aov' ? __('Average Order Value') : label,
        text: (row) => formatMeasureFigure(props.id, row.value),
        value: (row) => row.value,
    };
    const { format, better } = definition.value;
    const change: FigureColumn<MeasureBreakdownRowData> = {
        key: 'change',
        label: __('Change'),
        change: (row) => changeCell(format, row.value, row.previous, better),
        // A rate changes by points, the rest by percent, as shown.
        value: (row) =>
            format === 'percent'
                ? row.previous === null
                    ? null
                    : row.value - row.previous
                : row.changePct,
    };

    if (props.shareOf) {
        return [
            {
                key: 'share',
                label: props.shareOf,
                text: (row) => formatPercent(row.sharePct),
                value: (row) => row.sharePct,
            },
            { ...figure, label: __('This Period') },
            {
                key: 'previous',
                label: column.value,
                comparison: true,
                text: (row) => formatMeasureFigure(props.id, row.previous),
                value: (row) => row.previous,
            },
            ...(splitsPriceAndMix.value
                ? [
                      {
                          key: 'price',
                          label: __('Price Effect'),
                          comparison: true,
                          text: (row: MeasureBreakdownRowData) =>
                              formatEffect(row.priceEffect),
                          value: (row: MeasureBreakdownRowData) =>
                              row.priceEffect,
                      },
                      {
                          key: 'mix',
                          label: __('Mix Effect'),
                          comparison: true,
                          text: (row: MeasureBreakdownRowData) =>
                              formatEffect(row.mixEffect),
                          value: (row: MeasureBreakdownRowData) =>
                              row.mixEffect,
                      },
                  ]
                : [change]),
        ];
    }

    if (props.periods) {
        return [
            { ...figure, label: __('This Period') },
            {
                key: 'previous',
                label: column.value,
                comparison: true,
                text: (row) => formatMeasureFigure(props.id, row.previous),
                value: (row) => row.previous,
            },
            change,
        ];
    }

    if (props.id === 'grossProfit') {
        return [
            figure,
            {
                key: 'margin',
                label: __('Gross Margin %'),
                text: (row) => formatPercent(row.marginPct),
                value: (row) => row.marginPct,
            },
            change,
        ];
    }

    if (rows.value.some((row) => row.sharePct !== null)) {
        return [
            figure,
            {
                key: 'share',
                label: __('Share'),
                text: (row) => formatPercent(row.sharePct),
                value: (row) => row.sharePct,
            },
            change,
        ];
    }

    return [figure, change];
});
</script>

<template>
    <Panel :title="__(':measure Breakdown', { measure: __(definition.label) })">
        <template v-if="dimensions.length > 1" #actions>
            <SegmentedSwitch
                v-model="view.dimension"
                :aria-label="__('Break down by')"
                :options="
                    dimensions.map((value) => ({
                        value,
                        label: __(DIMENSIONS[value].label),
                    }))
                "
            />
        </template>
        <FigureTable
            :key="dimension"
            :rows="rows"
            :row-key="(row) => row.key"
            :name-label="__(DIMENSIONS[dimension].column)"
            :name="(row) => row.name"
            :href="rowHref"
            :opens-preview="dimension === 'outlets' || dimension === 'items'"
            :size="shareOf ? undefined : (row) => row.value"
            :columns="columns"
            :ranked-by="rankedBy"
            :row-noun="__(DIMENSIONS[dimension].noun)"
            :numbered="!shareOf"
        />
    </Panel>
</template>
