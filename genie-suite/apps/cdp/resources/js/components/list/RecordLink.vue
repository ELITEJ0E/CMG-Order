<script setup lang="ts">
import { computed } from 'vue';
import { rememberedLink } from '@/periodScope';
import { isPlainClick, openRecord } from '@/records';

/**
 * A link to a record (a Member, an order, a Segment, a Voucher) that opens its slide-in first (records.ts), as a row
 * does. A new tab or window still gets the full page; in a slide-in's frame, the slide-in moves to the record. A
 * record page with a period (a Segment, a Voucher, a tier) opens on the period the tab last showed, unless the link
 * names its own (`rememberedLink`).
 */
const props = defineProps<{
    href: string;
    /** The record's name as the row shows it, to head the slide-in while the page loads. */
    name?: string;
}>();

const link = computed(() => rememberedLink(props.href));

function open(event: MouseEvent): void {
    if (!isPlainClick(event)) {
        return;
    }

    event.preventDefault();
    openRecord(link.value, { title: props.name ?? null, opener: event.currentTarget as HTMLElement });
}
</script>

<template>
    <a :href="link" @click="open"><slot /></a>
</template>
