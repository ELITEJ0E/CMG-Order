<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@genie/ui/components/tooltip';

/**
 * A label that is its own tooltip trigger (hi-fi v1.2 `.bz-dt`): a dotted
 * underline under the words, and the definition in an ink box below them
 * on hover, tap or keyboard focus. It replaces the (i) beside a title.
 * The box is portaled, so a card that clips its content cannot cut it.
 */
defineProps<{
    /** The definition, already translated. */
    tip: string;
}>();
</script>

<template>
    <TooltipProvider :delay-duration="150">
        <Tooltip>
            <TooltipTrigger as-child>
                <span class="tip-label" tabindex="0"><slot /></span>
            </TooltipTrigger>
            <TooltipContent
                class="tip-box"
                side="bottom"
                align="start"
                :side-offset="10"
                :collision-padding="12"
            >
                {{ tip }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
