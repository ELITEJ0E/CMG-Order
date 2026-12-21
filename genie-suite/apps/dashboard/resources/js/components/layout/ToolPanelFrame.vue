<script setup lang="ts">
import { TopbarTip } from '@genie/ui/components/topbar';
import { IconX } from '@tabler/icons-vue';
import { __ } from '@/i18n';

/**
 * A tool panel's frame (hi-fi v0.1 `.u1-side`): a head as high as the top
 * bar, with the title at the page title's size and 28px icon buttons, over
 * the panel's body.
 */
defineProps<{
    title: string;
}>();

defineEmits<{
    close: [];
}>();

defineSlots<{
    /** A mark before the title, such as Ask Beely's. */
    icon?: () => unknown;
    /** Icon buttons left of Close, such as New Chat (`tb-ibtn`). */
    actions?: () => unknown;
    default?: () => unknown;
}>();
</script>

<template>
    <section class="tool-panel" :aria-label="title">
        <header class="tool-panel-head">
            <slot name="icon" />
            <h2 class="tool-panel-title">{{ title }}</h2>
            <slot name="actions" />
            <TopbarTip :text="__('Close')">
                <button
                    type="button"
                    class="tb-ibtn"
                    :aria-label="__('Close :panel', { panel: title })"
                    @click="$emit('close')"
                >
                    <IconX class="size-4" aria-hidden="true" />
                </button>
            </TopbarTip>
        </header>
        <div class="flex min-h-0 flex-1 flex-col">
            <slot />
        </div>
    </section>
</template>
