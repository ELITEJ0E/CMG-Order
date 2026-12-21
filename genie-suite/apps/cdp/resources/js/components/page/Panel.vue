<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import { exportCardAttributes } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import TipLabel from './TipLabel.vue';

/**
 * A card with a title (the design system's `.panel`; the Dashboard's Panel): the title row a control's height, the
 * title its own tooltip trigger when it has a definition, and the card's actions at the right of it, going under the
 * title only when both do not fit. The caption is a row of its own under them (CDP hi-fi v1.0 `.h-sub`), never
 * squeezed beside the actions. A card that opens a page (`href`) opens from anywhere on it, with a chevron in its
 * title row, as a KPI card does. In the page's Excel export a titled card is a sheet, named by its title, holding what
 * the drawings in it show (`exportCardAttributes`).
 */
withDefaults(
    defineProps<{
        title?: string;
        /** A line under the title saying what the card shows. */
        description?: string;
        /** The title's definition, shown from the title itself. */
        tooltip?: string;
        /** Extra classes on the card, such as `list-card` for a list that runs to its edges. */
        panelClass?: string;
        /** The page the card opens. */
        href?: string;
        /** The heading's level: a page's own cards are h2. */
        level?: 'h2' | 'h3';
    }>(),
    { level: 'h2' },
);

defineSlots<{
    default?: () => unknown;
    actions?: () => unknown;
    /** Right after the title, such as its How to read button. */
    'title-end'?: () => unknown;
}>();
</script>

<template>
    <Card :class="['midfi-surface midfi-surface--panel', 'flex min-w-0 flex-col gap-3', { 'panel--link': href }, panelClass]" v-bind="exportCardAttributes(title)">
        <div v-if="title || href || $slots.actions || description" class="panel-head min-w-0">
            <div class="panel-head-row">
                <component :is="level" v-if="title" class="midfi-panel-title truncate">
                    <Link v-if="href" :href="href" class="panel-link">{{ title }}</Link>
                    <TipLabel v-else-if="tooltip" :tip="tooltip">{{ title }}</TipLabel>
                    <template v-else>{{ title }}</template>
                </component>
                <slot name="title-end" />
                <div v-if="$slots.actions || href" class="panel-acts">
                    <slot name="actions" />
                    <IconChevronRight v-if="href" class="panel-chevron" aria-hidden="true" />
                </div>
            </div>
            <p v-if="description" class="midfi-panel-desc panel-desc">{{ description }}</p>
        </div>

        <div data-panel-body class="w-full min-w-0">
            <slot />
        </div>
    </Card>
</template>
