<script setup lang="ts">
import Panel from '@/components/page/Panel.vue';

/**
 * A settings view section (CDP prototype v1.1 `shell.js` `BK.vsec`, Settings Rules S1 to S5): its heading with a scope
 * line under it saying what the section governs, its one action at the right (a neutral Edit, Add Phone), over one card
 * of rows (`SettingRow`, `GoRow`). Sections stack in a `.vstack`, capped at 1080px, with a `SettingNote` under any.
 */
defineProps<{
    title: string;
    /** What the section governs: "Applied to every campaign and automation." */
    scope?: string;
}>();

defineSlots<{
    default?: () => unknown;
    /** The heading's one action. */
    action?: () => unknown;
    /** A chip after the heading. */
    badge?: () => unknown;
}>();
</script>

<template>
    <section class="vsec">
        <div class="vsec-hd">
            <div>
                <h2>{{ title }}<slot name="badge" /></h2>
                <p v-if="scope">{{ scope }}</p>
            </div>
            <slot name="action" />
        </div>
        <Panel panel-class="list-card vsec-card"><slot /></Panel>
    </section>
</template>
