<script setup lang="ts">
import { IconHelpCircle } from '@tabler/icons-vue';
import { openGuide } from '@/how-to-read';
import { __ } from '@/i18n';

/**
 * The (?) after a card's title that opens its How to read guide (CDP hi-fi v1.0 `howToBtn`): a 20px ghost button in
 * ink3, ink on hover. It goes in the Panel's `title-end` slot; its `HowToRead` has the same key.
 */
defineProps<{
    /** The guide's key. */
    guide: string;
}>();
</script>

<template>
    <button
        type="button"
        class="how-btn"
        :aria-label="__('How to read this')"
        :title="__('How to read this')"
        :aria-expanded="openGuide === guide"
        :data-test="`how-to-read-${guide}`"
        @click.stop="openGuide = guide"
    >
        <IconHelpCircle aria-hidden="true" />
    </button>
</template>
