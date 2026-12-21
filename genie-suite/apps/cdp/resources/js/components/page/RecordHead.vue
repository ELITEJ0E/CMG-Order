<script setup lang="ts">
import type { Component } from 'vue';
import type { IdTileKind } from '@/components/shell/pageTrail';

/**
 * A record page's header (CDP prototype v1.1's white record header: `campaign-page.js` `frame`, `segment.html`,
 * `tier.html`): the record's identity tile, its name and its chips, a caption under them, its actions at the right,
 * then the links row naming what it is (`entityLinks`), each link an icon and its words. In a slide-in (`html.cdp-embed`,
 * v1.1's `html.embed`) the slide-in's own header names the record, so the tile goes and the name is visually hidden;
 * the chips start the head, the actions follow as one wrapping row that fills the width, and the links stack as label
 * and value rows, each label from its item's `data-label`.
 *
 * On a full page the head, its links and the record's tabs sit in v1.1's white band (`.ent-top`, `shell.js`): edge to
 * edge across the work area from its top, closed by a hairline. In a slide-in the band is not drawn.
 */
defineOptions({ inheritAttrs: false });

defineProps<{
    name: string;
    /**
     * The record's kind, which colours its tile (`id-tile--seg`, `--camp`, `--auto`, `--vch`, `--tier`), or `grey` for a
     * record with no colour of its own (a Member, an order), its icon on a neutral circle.
     */
    kind: IdTileKind;
    /** The tile's icon. */
    icon: Component;
    /**
     * A Member's initials (v1.1 `initialsTile`), shown on the tile in place of the icon and given to the slide-in's
     * title bar; none for a Member with no name on record, who keeps the icon.
     */
    initials?: string;
    /** The name's `data-test`, e.g. `segment-name`. */
    nameTest: string;
}>();

defineSlots<{
    /** Status and kind chips after the name (`status-chip`, `tchip`). */
    chips?: () => unknown;
    /** A line under the name (a `<p>`). */
    caption?: () => unknown;
    /** The record's buttons (`page-btn`, `page-btn--sec`). */
    actions?: () => unknown;
    /**
     * The links row's items: a `Link` or `a` (an icon, then its words in a `span`), or a `span` for a plain value. Each
     * carries `data-label`, its label in v1.1's words (Members, Used In, Goal), which a slide-in shows beside it.
     */
    links?: () => unknown;
    /** The record's tabs (`SegTabs`), the band's last row. */
    tabs?: () => unknown;
}>();
</script>

<template>
    <div class="record-band" :class="{ 'record-band--tabs': $slots.tabs }" data-test="record-band">
        <div class="page-head record-head">
            <div class="min-w-0">
                <h1 class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="id-tile id-tile--lg" :class="[`id-tile--${kind}`, { 'id-tile--initials': initials }]" aria-hidden="true">
                        <template v-if="initials">{{ initials }}</template>
                        <component :is="icon" v-else />
                    </span>
                    <span class="min-w-0 break-words" :data-test="nameTest" data-record-name :data-record-initials="initials || undefined">{{ name }}</span>
                    <slot name="chips" />
                </h1>
                <slot name="caption" />
            </div>
            <div v-if="$slots.actions" class="page-head-acts">
                <slot name="actions" />
            </div>
        </div>

        <div v-if="$slots.links" class="rec-links" data-test="record-links">
            <slot name="links" />
        </div>

        <slot name="tabs" />
    </div>
</template>
