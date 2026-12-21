<script setup lang="ts">
import { Card } from '../card';
import Sparkline from '../charts/Sparkline.vue';
import { InfoTip } from '../panel';
import { KPI_CARD_CLASS } from './card-class';
import type { KpiCardData, KpiSentiment } from './types';

const props = defineProps<{
    kpi: KpiCardData;
    /** The info tip's accessible name (e.g. "About Net sales"); the label alone without it. */
    tooltipLabel?: string;
}>();

function pillClass(sentiment: KpiSentiment | undefined): string {
    if (sentiment === 'good') {
        return 'goodv';
    }

    if (sentiment === 'warn') {
        return 'warnv';
    }

    return 'flatv';
}

const hasDelta = () =>
    props.kpi.trend.percentage !== '' ||
    Boolean(props.kpi.previousLabel) ||
    Boolean(props.kpi.previousValue) ||
    Boolean(props.kpi.trend.context);
</script>

<template>
    <Card data-kpi-card :class="KPI_CARD_CLASS">
        <div v-if="kpi.icon" class="midfi-kicon" aria-hidden="true">
            <component :is="kpi.icon" class="midfi-kicon-svg" />
        </div>

        <div class="midfi-khead">
            <span class="midfi-kpi-label">
                {{ kpi.label }}
                <span class="midfi-labtail">
                    <span
                        v-if="kpi.periodQualifier"
                        class="midfi-panel-sub ml-0 font-normal"
                        >{{ kpi.periodQualifier }}</span
                    >
                    <InfoTip
                        :tooltip="kpi.tooltip"
                        :label="tooltipLabel ?? kpi.label"
                    />
                </span>
            </span>
        </div>

        <div class="pt-[5px]">
            <div class="midfi-kpi-value truncate tabular-nums">
                {{ kpi.value }}
            </div>
        </div>

        <div v-if="hasDelta()" class="midfi-delta">
            <div
                v-if="
                    kpi.previousLabel || kpi.previousValue || kpi.trend.context
                "
                class="midfi-dprev"
            >
                <span v-if="kpi.previousLabel" class="midfi-dpl">{{
                    kpi.previousLabel
                }}</span>
                <b v-if="kpi.previousValue">{{ kpi.previousValue }}</b>
                <span
                    v-else-if="kpi.trend.context && !kpi.previousLabel"
                    class="midfi-dpl"
                    >{{ kpi.trend.context }}</span
                >
            </div>

            <span
                v-if="kpi.trend.percentage"
                class="midfi-dpct"
                :class="pillClass(kpi.sentiment)"
            >
                <i
                    v-if="kpi.sentiment !== 'neutral' && kpi.trend.direction === 'up'"
                    class="tri up"
                />
                <i
                    v-else-if="
                        kpi.sentiment !== 'neutral' &&
                        kpi.trend.direction === 'down'
                    "
                    class="tri dn"
                />
                {{ kpi.trend.percentage }}
            </span>
        </div>

        <p v-if="kpi.subText" class="midfi-kpi-meta mt-1 truncate">
            {{ kpi.subText }}
        </p>

        <div v-if="kpi.sparkline" class="midfi-spark">
            <Sparkline
                :data="kpi.sparkline"
                :x-domain="kpi.sparklineXDomain"
                :sentiment="kpi.sentiment"
                :ends-today="kpi.sparklineEndsToday"
            />
        </div>
    </Card>
</template>
