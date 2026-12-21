<script setup lang="ts">
import BeelyMark from '@/components/ask/BeelyMark.vue';

/**
 * The icon of an Ask Beely button (hi-fi v1.2 `.u1-beelybtn`): the 18px mark,
 * which gives way to Beely pleased while the button is pointed at or focused
 * (`.beely-swap` in hifi.css). The top bar's button and, under 861px, the
 * floating one that stands in for it both draw it.
 */
</script>

<template>
    <span class="beely-swap">
        <BeelyMark class="beely-swap-rest" :size="18" />
        <BeelyMark class="beely-swap-hover" pose="pleased" :size="18" />
    </span>
</template>
