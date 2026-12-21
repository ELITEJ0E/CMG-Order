<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import { exportCardAttributes } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import TipLabel from './TipLabel.vue';

/**
 * The Dashboard's card with a title (hi-fi v1.2 `.panel`). Branched from
 * `@genie/ui`'s Panel, which the CDP still uses with its (i) tip: here a
 * title with a definition is itself the tooltip trigger, underlined with
 * dots (`TipLabel`). The prototype gives a definition only where the title
 * doesn't say it: Movers, Outlets by Time and by Rate, Menu Engineering,
 * Acquisition Funnel.
 *
 * A card that opens a page (`href`; the Sales page's mix cards) opens from
 * anywhere on it, with a chevron in its title row, as a KPI card does: its
 * title is the link, stretched over the card, so controls inside stay
 * their own.
 *
 * In the Excel export a titled panel is a card, its sheet named by its title
 * (`exportCardAttributes`).
 */
withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        /** A line under the title saying what the panel shows. */
        description?: string;
        /** The title's definition, shown from the title itself; none when omitted. */
        tooltip?: string;
        /** Extra classes on the panel card. */
        panelClass?: string;
        /** Tighter body gap for featured panels. */
        compact?: boolean;
        /** The page the whole card opens. */
        href?: string;
    }>(),
    {
        compact: false,
    },
);
</script>

<template>
    <Card
        :class="[
            'midfi-surface midfi-surface--panel',
            'flex min-h-[200px] min-w-0 flex-col',
            compact ? 'gap-0' : 'gap-3',
            { 'panel--link': href },
            panelClass,
        ]"
        v-bind="exportCardAttributes(title)"
    >
        <div
            v-if="
                title ||
                subtitle ||
                href ||
                $slots.actions ||
                $slots['header-end']
            "
            class="panel-head flex min-h-[var(--ctrl-h)] min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-3"
            :class="$slots['header-end'] ? 'midfi-phead' : ''"
        >
            <!-- The title row (hi-fi v1.2 `.panel > .phead`): a control's height, the title centred with any controls
                 in it. Wraps on the title's 12rem, not on its description's length: the actions drop below, 12px
                 under it, only when they truly do not fit beside it, as on a phone. The title's line, what follows
                 the row and My Dashboard's pinned row are in hifi.css (A card's title row). -->
            <div class="panel-head-title min-w-0 flex-1 basis-48">
                <h3 class="midfi-panel-title truncate">
                    <Link v-if="href" :href="href" class="panel-link">{{
                        title
                    }}</Link>
                    <TipLabel v-else-if="tooltip" :tip="tooltip">{{
                        title
                    }}</TipLabel>
                    <template v-else>{{ title }}</template>
                    <span v-if="subtitle" class="midfi-panel-sub font-normal">{{
                        subtitle
                    }}</span>
                </h3>
                <p v-if="description" class="midfi-panel-desc">
                    {{ description }}
                </p>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <slot name="header-end" />
                <slot name="actions" />
                <IconChevronRight
                    v-if="href"
                    class="panel-chevron"
                    aria-hidden="true"
                />
            </div>
        </div>

        <div
            data-panel-body
            class="w-full min-w-0"
            :class="compact ? 'pt-3' : ''"
        >
            <slot />
        </div>
    </Card>
</template>
