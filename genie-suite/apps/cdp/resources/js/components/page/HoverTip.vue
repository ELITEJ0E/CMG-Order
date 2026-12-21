<script setup lang="ts">
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@genie/ui/components/tooltip';

/**
 * A definition for the one control in the slot (a column's header, a list's tab), shown on hover or keyboard focus in
 * the design system's ink box under it, as TipLabel's. The control keeps its own click: a header still sorts or opens
 * its menu. With no tip, the control alone. A popover's trigger in the slot anchors the tooltip, not its popover: give
 * the popover a `PopoverAnchor` outside the HoverTip (ColumnMenu's).
 */
defineProps<{
    /** The definition, already translated. */
    tip?: string;
}>();
</script>

<template>
    <TooltipProvider v-if="tip" :delay-duration="150">
        <Tooltip>
            <TooltipTrigger as-child>
                <slot />
            </TooltipTrigger>
            <TooltipContent class="tip-box" side="bottom" align="start" :side-offset="10" :collision-padding="12" data-test="hover-tip">
                {{ tip }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
    <slot v-else />
</template>
