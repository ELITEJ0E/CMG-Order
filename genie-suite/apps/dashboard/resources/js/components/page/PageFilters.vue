<script setup lang="ts">
import {
    CompareFilter,
    PeriodFilter,
    providePeriodScope,
} from '@genie/ui/components/period-filter';
import { useExportPage } from '@genie/ui/lib/page-export';
import type { AboutLine } from '@genie/ui/lib/page-export';
import {
    IconMapPin,
    IconRotate,
    IconShoppingBag,
    IconStack2,
} from '@tabler/icons-vue';
import { computed, onBeforeUnmount, useTemplateRef, watch } from 'vue';
import DimensionFilter from '@/components/filters/DimensionFilter.vue';
import FiltersSheet from '@/components/filters/FiltersSheet.vue';
import type {
    SheetDimension,
    SheetDimensionKey,
} from '@/components/filters/FiltersSheet.vue';
import OutletsFilter from '@/components/filters/OutletsFilter.vue';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { useDashboardPeriodScope } from '@/composables/useDashboardPeriodScope';
import { __ } from '@/i18n';
import { parseIsoDate } from '@/lib/date-range';
import { momentText, spanText } from '@/lib/date-text';
import { dimensionLabel, outletsLabel, valueText } from '@/lib/filter-pill';
import type {
    DashboardFilterOption,
    DashboardFilterState,
} from '@/types/dashboard';

export type PageFilterControl =
    | 'period'
    | 'outlets'
    | 'channels'
    | 'orderTypes';

/**
 * A page's filter bar (IA v0.3, hi-fi v0.1 spec Filters): the controls the
 * page reads, in the wireframe's order, then Reset for just those controls,
 * shown while any of them is away from its default. From 768px wide the bar
 * stays pinned at the top while the page scrolls (hi-fi v1.1), and it tells
 * the page's tables where its bottom edge is (`--pin-top` on the scroll
 * region), so their pinned header rows stop under it.
 *
 * Where the bar is too narrow for a pill each (hi-fi v1.2 folds them at a
 * 480px window), Outlets, Channels and Order Types fold into one Filters pill
 * and its sheet (`FiltersSheet`). It is the bar's own width that decides
 * (hifi.css, The filter bar folds), so a split window or a narrow pane folds
 * too; one dimension alone stays a pill.
 *
 * A page with a filter bar is a page of figures: it offers Export, as a PDF
 * or as Excel (step 13), a sheet per card, then one saying what was
 * exported, the bar's own controls as they stand (`useExportPage`).
 */
const props = withDefaults(
    defineProps<{
        controls?: PageFilterControl[];
    }>(),
    {
        controls: () => ['period', 'outlets', 'channels', 'orderTypes'],
    },
);

const { filters, filterOptions, apply, reset, differsFromDefault } =
    useDashboardFilters();

/** The Period and Compare pills read and change the filters through it. */
providePeriodScope(useDashboardPeriodScope());

const CONTROL_KEYS: Record<PageFilterControl, (keyof DashboardFilterState)[]> =
    {
        period: [
            'period',
            'startDate',
            'endDate',
            'compareStartDate',
            'compareEndDate',
        ],
        outlets: ['outlets'],
        channels: ['channels'],
        orderTypes: ['orderTypes'],
    };

const ORDER: PageFilterControl[] = [
    'period',
    'outlets',
    'channels',
    'orderTypes',
];

const shown = computed(() =>
    ORDER.filter((control) => props.controls.includes(control)),
);
const resetKeys = computed(() =>
    shown.value.flatMap((control) => CONTROL_KEYS[control]),
);
const canReset = computed(() => differsFromDefault(resetKeys.value));

const bar = useTemplateRef<HTMLElement>('bar');
let region: HTMLElement | null = null;
let resizes: ResizeObserver | null = null;

/**
 * The bar's bottom edge while pinned, from the scroll region's top. Where the
 * bar does not pin (phones), the region's own default stands: under the top
 * bar.
 */
function placePinTop() {
    if (!bar.value || !region) {
        return;
    }

    const style = getComputedStyle(bar.value);

    if (style.position !== 'sticky') {
        region.style.removeProperty('--pin-top');

        return;
    }

    region.style.setProperty(
        '--pin-top',
        `${Math.max(0, bar.value.offsetHeight + parseFloat(style.top))}px`,
    );
}

function release() {
    resizes?.disconnect();
    resizes = null;
    region?.style.removeProperty('--pin-top');
    region = null;
}

watch(bar, (element) => {
    release();
    region = element?.closest<HTMLElement>('[scroll-region]') ?? null;

    if (!element || !region || typeof ResizeObserver === 'undefined') {
        return;
    }

    resizes = new ResizeObserver(placePinTop);
    resizes.observe(element, { box: 'border-box' });
    placePinTop();
});

onBeforeUnmount(release);

function withoutAll(ids: string[], allId: string): string[] {
    return ids.filter((id) => id !== allId);
}

const outletOptions = computed(() =>
    (filterOptions.value?.outlets ?? []).filter(
        (option) => option.id !== 'all-outlets',
    ),
);
const channelOptions = computed(() =>
    (filterOptions.value?.channels ?? []).filter(
        (option) => option.id !== 'all-channels',
    ),
);
const orderTypeOptions = computed(() =>
    (filterOptions.value?.orderTypes ?? []).filter(
        (option) => option.id !== 'all-order-types',
    ),
);

const ALL_ID: Record<SheetDimensionKey, string> = {
    outlets: 'all-outlets',
    channels: 'all-channels',
    orderTypes: 'all-order-types',
};

function change(key: SheetDimensionKey, ids: string[]) {
    if (!filters.value) {
        return;
    }

    apply({ ...filters.value, [key]: ids.length === 0 ? [ALL_ID[key]] : ids });
}

/** The page's dimensions, as the Filters sheet lists them. */
const dimensions = computed<SheetDimension[]>(() => {
    if (!filters.value) {
        return [];
    }

    const current = filters.value;
    const all: SheetDimension[] = [
        {
            key: 'outlets',
            name: __('Outlets'),
            icon: IconMapPin,
            options: outletOptions.value,
            modelValue: withoutAll(current.outlets, ALL_ID.outlets),
            value: '',
        },
        {
            key: 'channels',
            name: __('Channels'),
            icon: IconStack2,
            options: channelOptions.value,
            modelValue: withoutAll(current.channels, ALL_ID.channels),
            value: '',
        },
        {
            key: 'orderTypes',
            name: __('Order Types'),
            icon: IconShoppingBag,
            options: orderTypeOptions.value,
            modelValue: withoutAll(current.orderTypes, ALL_ID.orderTypes),
            value: '',
        },
    ];

    return all
        .filter((dimension) => shown.value.includes(dimension.key))
        .map((dimension) => ({
            ...dimension,
            value: valueText(
                (dimension.key === 'outlets' ? outletsLabel : dimensionLabel)(
                    dimension.modelValue,
                    dimension.options,
                ),
            ),
        }));
});

/** Two dimensions or more fold into Filters where the bar is narrow; one alone stays a pill. */
const folds = computed(() => dimensions.value.length > 1);

const sheetKeys = computed(() =>
    dimensions.value.flatMap((dimension) => CONTROL_KEYS[dimension.key]),
);
const sheetApplied = computed(() => differsFromDefault(sheetKeys.value));

/** A range of days as the page names it, or blank. */
function daysText(start: string, end: string): string {
    const from = parseIsoDate(start);
    const to = parseIsoDate(end);

    return from && to ? spanText({ start: from, end: to }) : '';
}

/** The names of the options picked, or "All" with none picked. */
function picked(ids: string[], options: DashboardFilterOption[]): string {
    return ids.length === 0
        ? __('All')
        : ids
              .map(
                  (id) =>
                      options.find((option) => option.id === id)?.label ?? id,
              )
              .join(', ');
}

/**
 * Excel's About sheet, its last: what was exported, by the controls this
 * bar shows, as they stand, then when.
 */
useExportPage((): AboutLine[] => {
    const exported = { label: __('Exported'), value: momentText(new Date()) };
    const current = filters.value;

    if (!current) {
        return [exported];
    }

    const lines: AboutLine[] = [];

    if (shown.value.includes('period')) {
        const compared = daysText(
            current.compareStartDate,
            current.compareEndDate,
        );

        lines.push({
            label: __('Period'),
            value: daysText(current.startDate, current.endDate),
        });

        if (compared) {
            lines.push({ label: __('Compared with'), value: compared });
        }
    }

    // The bar's dimensions, those it shows only.
    for (const dimension of dimensions.value) {
        lines.push({
            label: dimension.name,
            value: picked(dimension.modelValue, dimension.options),
        });
    }

    return [...lines, exported];
});
</script>

<template>
    <div v-if="filters" ref="bar" class="filter-bar" data-page-export-exclude>
        <template v-for="control in shown" :key="control">
            <template v-if="control === 'period'">
                <PeriodFilter />
                <CompareFilter />
            </template>

            <OutletsFilter
                v-else-if="control === 'outlets'"
                :class="{ 'filter-bar-dim': folds }"
                :options="outletOptions"
                :model-value="withoutAll(filters.outlets, ALL_ID.outlets)"
                @update:model-value="change('outlets', $event)"
            />

            <DimensionFilter
                v-else-if="control === 'channels'"
                :class="{ 'filter-bar-dim': folds }"
                :name="__('Channels')"
                :icon="IconStack2"
                :options="channelOptions"
                :model-value="withoutAll(filters.channels, ALL_ID.channels)"
                @update:model-value="change('channels', $event)"
            />

            <DimensionFilter
                v-else-if="control === 'orderTypes'"
                :class="{ 'filter-bar-dim': folds }"
                :name="__('Order Types')"
                :icon="IconShoppingBag"
                :options="orderTypeOptions"
                :model-value="withoutAll(filters.orderTypes, ALL_ID.orderTypes)"
                @update:model-value="change('orderTypes', $event)"
            />
        </template>

        <FiltersSheet
            v-if="folds"
            :dimensions="dimensions"
            :applied="sheetApplied"
            @change="change"
            @reset="reset(sheetKeys)"
        />

        <button
            v-if="canReset"
            type="button"
            class="filter-reset"
            :title="__('Put every filter in this bar back to its default')"
            @click="reset(resetKeys)"
        >
            <IconRotate aria-hidden="true" />
            {{ __('Reset') }}
        </button>
    </div>
</template>
