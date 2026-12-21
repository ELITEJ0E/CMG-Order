<script setup lang="ts">
import { __ } from '@/i18n';

/** A guide's What to Look For (CDP hi-fi v1.0 `.gw`): the good sign and the one to watch, each after its chip. */
defineProps<{
    good: string;
    watch: string;
}>();
</script>

<template>
    <h3>{{ __('What to Look For') }}</h3>
    <div class="gw">
        <span class="gchip gchip--good">{{ __('Good') }}</span>
        <span>{{ good }}</span>
        <span class="gchip gchip--watch">{{ __('Watch') }}</span>
        <span>{{ watch }}</span>
    </div>
</template>
