<script setup lang="ts">
import type { KpiCardData } from '@genie/ui/components/kpi';
import { exportCardAttributes } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import { computed, useId } from 'vue';
import { changeText } from '@/lib/change-status';
import { SPARK_HEIGHT, SPARK_WIDTH, sparkArea } from '@/lib/kpi-spark-area';

/**
 * The Dashboard's KPI card (hi-fi v0.1 `.kcard.ktremor-card18`): the name,
 * a chevron when the card opens a page, the figure, what it is of ("36.1%
 * of members"), its change with the comparison beside it, and an area spark line in the change's colour. The
 * name's definition shows on hover. `@genie/ui`'s `KpiCard`, which the CDP
 * uses, keeps the midfi look until the CDP moves to this one. In the Excel
 * export it is a card, its sheet named as it is (`exportCardAttributes`).
 */
const props = defineProps<{
    kpi: KpiCardData & {
        noComparison?: string;
        comparisonHover?: string;
    };
    /** The page the card opens; the whole card is the link. */
    href?: string;
    /** Why there is no figure, such as a missing mart: the card is dashed. */
    unavailable?: string;
}>();

const tipId = useId();
const fillId = useId();

const sentiment = computed(() => {
    if (props.kpi.sentiment === 'good') {
        return 'good';
    }

    return props.kpi.sentiment === 'warn' ? 'warn' : 'flat';
});

const triangle = computed(() => {
    const { direction } = props.kpi.trend;

    return props.kpi.sentiment === 'neutral' || direction === 'steady'
        ? null
        : direction;
});

/**
 * Beside the pill: what it is against; without a change, why ("No data
 * for 2024", Guidelines §7.3).
 */
const comparison = computed(() =>
    props.kpi.trend.percentage
        ? props.kpi.previousLabel
        : (props.kpi.trend.context ?? props.kpi.noComparison),
);

const spark = computed(() =>
    props.unavailable || !props.kpi.sparkline
        ? null
        : sparkArea(props.kpi.sparkline, props.kpi.sparklineXDomain),
);
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        class="kpi-card"
        :class="[
            `kpi-card--${sentiment}`,
            { 'kpi-card--link': href, 'kpi-card--missing': unavailable },
        ]"
        :aria-describedby="href ? tipId : undefined"
        v-bind="exportCardAttributes(kpi.label)"
    >
        <div class="kpi-card-head">
            <span
                class="kpi-card-label"
                :tabindex="href ? undefined : 0"
                :aria-describedby="href ? undefined : tipId"
            >
                {{ kpi.label }}
            </span>
            <span :id="tipId" class="kpi-card-tip" aria-hidden="true">
                <b>{{ kpi.label }}</b>
                <span>{{ kpi.tooltip }}</span>
            </span>
            <IconChevronRight
                v-if="href"
                class="kpi-card-chevron"
                aria-hidden="true"
            />
        </div>

        <span class="kpi-card-value">{{ unavailable ? '—' : kpi.value }}</span>

        <!-- What the figure is of, between it and its change (hi-fi v1.2 `.c18-second`). -->
        <p v-if="kpi.subText && !unavailable" class="kpi-card-sub">
            {{ kpi.subText }}
        </p>

        <p v-if="unavailable" class="kpi-card-note">{{ unavailable }}</p>
        <div
            v-else-if="kpi.trend.percentage || comparison"
            class="kpi-card-change"
        >
            <span v-if="kpi.trend.percentage" class="kpi-card-pill">
                <i
                    v-if="triangle"
                    class="kpi-card-tri"
                    :class="`kpi-card-tri--${triangle}`"
                    aria-hidden="true"
                />
                {{ changeText(kpi.trend.percentage) }}
            </span>
            <span
                v-if="comparison"
                class="kpi-card-vs"
                :title="kpi.trend.percentage ? kpi.comparisonHover : undefined"
            >
                {{ comparison }}
            </span>
        </div>

        <svg
            v-if="spark"
            class="kpi-card-spark"
            :viewBox="`0 0 ${SPARK_WIDTH} ${SPARK_HEIGHT}`"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <defs>
                <linearGradient :id="fillId" x1="0" y1="0" x2="0" y2="1">
                    <stop
                        offset="0%"
                        stop-color="currentColor"
                        stop-opacity="0.22"
                    />
                    <stop
                        offset="100%"
                        stop-color="currentColor"
                        stop-opacity="0"
                    />
                </linearGradient>
            </defs>
            <polygon :fill="`url(#${fillId})`" :points="spark.area" />
            <polyline class="kpi-card-spark-line" :points="spark.line" />
        </svg>
    </component>
</template>
