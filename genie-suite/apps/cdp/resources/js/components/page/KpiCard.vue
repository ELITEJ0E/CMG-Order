<script setup lang="ts">
import { changeCell, exportCardAttributes, printedCell, textCell, useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import { computed, useId } from 'vue';
import type { Change } from '@/change';
import { __ } from '@/i18n';
import { SPARK_HEIGHT, SPARK_WIDTH, sparkArea } from '@/kpi-spark';

/**
 * A KPI card (the design system's `.kpi-card`; the Dashboard's KpiCard): the name, its definition on hover or focus, a
 * chevron when the card opens a page, the figure, what it is of, its change with what it is against, and a spark line
 * in the change's colour. A card with no spark line is as tall as its words (`--flat`). In the page's Excel export it
 * is a sheet, named as it is: its figure, its change and what that is against.
 */
const props = defineProps<{
    label: string;
    /** The name's definition. */
    tooltip?: string;
    value: string;
    /** Under the figure: "all time", "136 expire on 4 Nov 2027". */
    sub?: string;
    /** Under the change, where the figure's basis differs (`shell.js` `kpiCard` `basis`): "17.3% above Guest AOV". */
    basis?: string;
    /** The change against the comparison, null when there is none. */
    change?: Change | null;
    /** Beside the change: "vs prev 28 days". */
    against?: string;
    /** In the change's place when there is none: "in the chosen dates", "on 5 Dec 2026". */
    note?: string;
    /** A value a day across the period. */
    spark?: (number | null)[];
    /** The page the card opens; the whole card is the link. */
    href?: string;
}>();

const tipId = useId();
const fillId = useId();

const status = computed(() => props.change?.status ?? 'flat');
/**
 * No change against nothing (prototype v1.1 `cards-campaigns.js` `can`, `voucher-performance.html`): what the figure
 * is set against shows only beside its change, so a period before with no figure, or one of nothing, shows neither.
 */
const caption = computed(() => (props.change ? props.against : props.note));
const area = computed(() => (props.spark ? sparkArea(props.spark) : null));
useExportSection(() => ({
    columns: [__('Figure'), __('Change'), ''],
    rows: [
        [
            printedCell(props.value),
            props.change ? changeCell({ value: props.change.text, direction: props.change.direction }) : textCell(null),
            // Its sub-line, what it is set against and its basis, all, as the card shows them.
            textCell([props.sub, caption.value, props.basis].filter((line) => line !== undefined && line !== null && line !== '').join(' · ')),
        ],
    ],
}));
const triangle = computed(() => (props.change && props.change.status !== 'flat' && props.change.direction !== 'steady' ? props.change.direction : null));
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="kpi-card"
        :class="[`kpi-card--${status === 'good' ? 'good' : status === 'bad' ? 'warn' : 'flat'}`, { 'kpi-card--link': href, 'kpi-card--flat': !area }]"
        :aria-describedby="href && tooltip ? tipId : undefined"
        v-bind="exportCardAttributes(label)"
    >
        <div class="kpi-card-head">
            <span class="kpi-card-label" :tabindex="tooltip && !href ? 0 : undefined" :aria-describedby="tooltip && !href ? tipId : undefined">{{ label }}</span>
            <span v-if="tooltip" :id="tipId" class="kpi-card-tip" aria-hidden="true">
                <b>{{ label }}</b>
                <span>{{ tooltip }}</span>
            </span>
            <IconChevronRight v-if="href" class="kpi-card-chevron" aria-hidden="true" />
        </div>
        <span class="kpi-card-value">{{ value }}</span>
        <p v-if="sub" class="kpi-card-sub">{{ sub }}</p>
        <div v-if="change || caption" class="kpi-card-change">
            <span v-if="change" class="kpi-card-pill" data-test="kpi-change">
                <i v-if="triangle" class="kpi-card-tri" :class="`kpi-card-tri--${triangle}`" aria-hidden="true" />
                {{ change.text }}
            </span>
            <span v-if="caption" class="kpi-card-vs" data-test="kpi-against">{{ caption }}</span>
        </div>
        <p v-if="basis" class="kpi-card-basis" data-test="kpi-basis">{{ basis }}</p>
        <svg v-if="area" class="kpi-card-spark" :viewBox="`0 0 ${SPARK_WIDTH} ${SPARK_HEIGHT}`" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient :id="fillId" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="currentColor" stop-opacity="0.22" />
                    <stop offset="100%" stop-color="currentColor" stop-opacity="0" />
                </linearGradient>
            </defs>
            <polygon :fill="`url(#${fillId})`" :points="area.area" />
            <polyline class="kpi-card-spark-line" :points="area.line" />
        </svg>
    </component>
</template>
