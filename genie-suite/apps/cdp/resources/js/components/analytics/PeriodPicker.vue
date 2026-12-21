<script setup lang="ts">
import { CompareFilter, PeriodFilter, providePeriodScope } from '@genie/ui/components/period-filter';
import { useExportPage } from '@genie/ui/lib/page-export';
import { onBeforeUnmount, useTemplateRef, watch } from 'vue';
import { __, formatDate, formatDateTime } from '@/i18n';
import { compareExportText, createPeriodScope, periodExportText, rememberPeriod } from '@/periodScope';
import type { AnalyticsPeriod } from '@/types/cdp';

/**
 * The period a page reports on (W16, the user's decision: feedback item 2), as the suite's shared Period pill (the
 * Dashboard's, Period and Comparison Guidelines §5): presets, From and To with a calendar, and ‹ › to step a day, a
 * month or a year; beside it, where the CDP's history starts (D12) and the as-of date. On a page that compares, the
 * shared Compare pill follows (§6): Previous Period, Previous Year or Custom Range, and Match By where it moves the
 * dates. Neither pill has hover text (prototype v1.1 `shell.js` `refreshButton`, as v1.2). All Orders compares
 * nothing. The page's other pills follow in the slot. A pick visits the page with the new `period`, `compare` and
 * `align` (`periodScope.ts`); the period is kept for the tab's next period page, which the side menu opens with it.
 *
 * From 768px wide the bar stays pinned under the top bar while the page scrolls (the design system's filter bar,
 * hi-fi v1.1; prototype v1.1 `.pbar`), and tells the page's pinned table headers where its bottom edge is (`--pin-top`
 * on the scroll region, as the Dashboard's PageFilters).
 *
 * A page with a period offers Export (prototype v1.1 `wireExport`); Excel's About sheet says the period, what it is
 * compared with, the as-of date and when it was exported. The bar's buttons stay out of the PDF.
 */
const props = defineProps<{
    period: AnalyticsPeriod;
    firstOrderOn: string;
    asOf: string;
    compare?: boolean;
}>();

providePeriodScope(createPeriodScope(() => props));

watch(() => props.period.query, rememberPeriod, { immediate: true });

useExportPage(() => {
    const compared = props.compare ? compareExportText(props.period) : null;

    return [
        { label: __('Period'), value: periodExportText(props.period) },
        ...(compared === null ? [] : [{ label: __('Compared with'), value: compared }]),
        { label: __('As of'), value: formatDate(props.asOf) },
        { label: __('Exported'), value: formatDateTime(new Date().toISOString()) },
    ];
});

defineSlots<{
    default?: () => unknown;
    /** The page's buttons, at the bar's right (`voucher-performance.html`: All Vouchers, Add Voucher). */
    actions?: () => unknown;
}>();

const bar = useTemplateRef<HTMLElement>('bar');
let region: HTMLElement | null = null;
let resizes: ResizeObserver | null = null;

/** The bar's bottom edge while pinned, from the scroll region's top; where it does not pin, the region's own stands. */
function placePinTop(): void {
    if (!bar.value || !region) {
        return;
    }

    const style = getComputedStyle(bar.value);

    if (style.position !== 'sticky') {
        region.style.removeProperty('--pin-top');

        return;
    }

    region.style.setProperty('--pin-top', `${Math.max(0, bar.value.offsetHeight + parseFloat(style.top))}px`);
}

function release(): void {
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
</script>

<template>
    <div ref="bar" class="filter-bar filter-bar--pinned" data-test="period-picker">
        <PeriodFilter :hover="false" />
        <CompareFilter v-if="compare" :hover="false" />
        <slot />
        <span v-if="period.cut" class="filter-bar-note" data-test="period-cut">
            {{ __('From :date, when the CDP recorded its first order', { date: formatDate(firstOrderOn) }) }}
        </span>
        <span class="filter-bar-note filter-bar-note--end">{{ __('As of :date', { date: formatDate(asOf) }) }}</span>
        <div v-if="$slots.actions" class="page-bar-acts" data-page-export-exclude>
            <slot name="actions" />
        </div>
    </div>
</template>
