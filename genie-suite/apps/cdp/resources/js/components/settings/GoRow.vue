<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconChevronRight, IconExternalLink } from '@tabler/icons-vue';

/**
 * A view section's go-row (CDP prototype v1.1 `shell.js` `BK.go`, Settings Rules S3, Set Elsewhere): a tinted row that
 * opens where the setting lives, its name and line on the left, its value, where it goes and a chevron on the right. A
 * row to another product opens it in a new tab, with the external-link mark.
 */
const props = defineProps<{
    href: string;
    label: string;
    desc?: string;
    value?: string;
    /** Where it opens: "Back Office", "Tiers". */
    to?: string;
    /** Another product's page, in a new tab. */
    external?: boolean;
}>();
</script>

<template>
    <component
        :is="props.external ? 'a' : Link"
        :href="href"
        :target="external ? '_blank' : undefined"
        :rel="external ? 'noopener' : undefined"
        class="mac-row vrow-go"
    >
        <div class="min-w-0">
            <div class="mac-row-k">{{ label }}</div>
            <div v-if="desc" class="mac-row-d">{{ desc }}</div>
        </div>
        <div class="mac-row-v">
            <span v-if="value" class="vrow-go-v">{{ value }}</span>
            <span v-if="to" class="vrow-go-to">{{ to }}</span>
            <IconExternalLink v-if="external" class="vrow-go-i" aria-hidden="true" />
            <IconChevronRight v-else class="vrow-go-i" aria-hidden="true" />
        </div>
    </component>
</template>
