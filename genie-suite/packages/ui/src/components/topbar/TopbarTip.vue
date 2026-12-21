<script setup lang="ts">
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '../tooltip';

/**
 * The top bar's tooltip (hi-fi v0.1 `.u1-tip`; CDP prototype v1.1 `.tb-hint`): ink, 13px semibold, under the control it
 * names. The slot is the control itself.
 */
defineProps<{
    /** Already translated. */
    text: string;
}>();
</script>

<template>
    <TooltipProvider :delay-duration="300">
        <Tooltip>
            <TooltipTrigger as-child>
                <slot />
            </TooltipTrigger>
            <TooltipContent side="bottom" :side-offset="8" class="rounded-(--r-inner) px-3 py-2 text-[13px] font-semibold">
                {{ text }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
