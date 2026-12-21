<script setup lang="ts">
import { IconInfoCircle } from '@tabler/icons-vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '../tooltip';

defineProps<{
    tooltip: string;
    /** Accessible name of the button, already translated by the caller. */
    label: string;
}>();
</script>

<template>
    <TooltipProvider>
        <Tooltip>
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="midfi-info-trigger"
                    :aria-label="label"
                >
                    <IconInfoCircle />
                </button>
            </TooltipTrigger>
            <TooltipContent class="midfi-info-tip">
                {{ tooltip }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
