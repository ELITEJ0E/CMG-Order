<script setup lang="ts">
import { __ } from '@/i18n';
import { quadrantName } from '@/lib/menu-engineering';
import type { MenuQuadrant } from '@/types/generated/Menu';

/**
 * An item's Menu Engineering group (hi-fi v1.2, All Items): its name on the
 * group's tint, from the `--grp-*` tokens.
 */
defineProps<{ group: MenuQuadrant }>();
</script>

<template>
    <span class="grp-badge" :class="`grp-badge--${group}`">{{
        __(quadrantName(group))
    }}</span>
</template>
