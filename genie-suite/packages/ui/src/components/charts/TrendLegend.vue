<script setup lang="ts">
export type TrendLegendSwatch =
    | 'solid'
    | 'prev'
    | 'today'
    | 'spark'
    | 'fill'
    | 'fill-alt2'
    | 'fill-barc';

export interface TrendLegendItem {
    label: string;
    swatch?: TrendLegendSwatch;
    /** A solid swatch in this colour, for a series with its own (a stage, a tier). */
    color?: string;
}

defineProps<{
    items: TrendLegendItem[];
}>();

function swatchClass(swatch?: TrendLegendSwatch): string {
    switch (swatch) {
        case 'prev':
            return 'midfi-sw midfi-sw-prev';
        case 'today':
            return 'midfi-sw midfi-sw-today';
        case 'spark':
            return 'midfi-sw midfi-sw-spark';
        case 'fill':
            return 'midfi-sw midfi-sw-fill';
        case 'fill-alt2':
            return 'midfi-sw midfi-sw-fill midfi-sw-alt2';
        case 'fill-barc':
            return 'midfi-sw midfi-sw-fill midfi-sw-barc';
        case 'solid':
        default:
            return 'midfi-sw';
    }
}
</script>

<template>
    <div class="midfi-tlegend">
        <span
            v-for="(item, index) in items"
            :key="`${item.label}-${index}`"
            class="midfi-tchip"
        >
            <i
                :class="swatchClass(item.swatch)"
                :style="item.color ? { background: item.color, borderTopColor: item.color } : undefined"
            />
            {{ item.label }}
        </span>
    </div>
</template>
