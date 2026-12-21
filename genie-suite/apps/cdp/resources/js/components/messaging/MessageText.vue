<script setup lang="ts">
import { computed } from 'vue';
import { textParts } from '@/whatsapp';

/**
 * A message's text as its channel shows it (`textParts`): WhatsApp's *bold*, _italic_ and ~strike~ (`rich`), line
 * breaks, and each blank in the light brand tint, as its value or, without one or when `raw`, as {{field}} itself.
 */
const props = withDefaults(defineProps<{ text: string; fill?: (key: string) => string | null; rich?: boolean; raw?: boolean; blankClass?: string }>(), {
    fill: () => null,
    rich: true,
    raw: false,
    blankClass: 'wac-v',
});

const parts = computed(() => textParts(props.text, props.raw ? () => null : props.fill, props.rich));

/** A blank's value, or the blank itself; built here, as braces cannot be written in the template. */
function shown(part: { key: string; value: string | null }): string {
    return part.value ?? `{{${part.key}}}`;
}

function tag(part: { bold?: boolean; italic?: boolean; strike?: boolean }): string {
    return part.bold ? 'b' : part.italic ? 'i' : part.strike ? 's' : 'span';
}
</script>

<template>
    <template v-for="(part, i) in parts" :key="i">
        <br v-if="part.kind === 'break'" />
        <component :is="tag(part)" v-else-if="part.kind === 'text'" :class="{ 'msg-italic': part.italic }">{{ part.text }}</component>
        <component :is="tag(part)" v-else :class="[blankClass, { nb: shown(part).length <= 32, 'msg-italic': part.italic }]" :data-blank="part.key">{{ shown(part) }}</component>
    </template>
</template>
