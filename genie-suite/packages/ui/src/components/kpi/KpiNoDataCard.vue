<script setup lang="ts">
import type { FunctionalComponent, SVGAttributes } from 'vue';
import { Card } from '../card';
import { InfoTip } from '../panel';
import { KPI_CARD_CLASS } from './card-class';

/** A KPI card with nothing to show: why, in the caller's words. */
defineProps<{
    label: string;
    tooltip: string;
    title: string;
    message: string;
    /** The info tip's accessible name (e.g. "About Net sales"); the label alone without it. */
    tooltipLabel?: string;
    icon?: FunctionalComponent<SVGAttributes>;
}>();
</script>

<template>
    <Card data-kpi-card :class="KPI_CARD_CLASS">
        <div v-if="icon" class="midfi-kicon" aria-hidden="true">
            <component :is="icon" class="midfi-kicon-svg" />
        </div>

        <div class="midfi-khead">
            <span class="midfi-kpi-label">
                {{ label }}
                <span class="midfi-labtail">
                    <InfoTip :tooltip="tooltip" :label="tooltipLabel ?? label" />
                </span>
            </span>
        </div>

        <div class="midfi-empty flex-1 py-2">
            <p class="midfi-empty-title">
                {{ title }}
            </p>
            <p class="midfi-empty-msg line-clamp-2">
                {{ message }}
            </p>
        </div>
    </Card>
</template>
