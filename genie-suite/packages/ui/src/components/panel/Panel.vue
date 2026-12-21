<script setup lang="ts">
import { Card } from '../card';
import InfoTip from './InfoTip.vue';

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        /** A line under the title saying what the panel shows. */
        description?: string;
        /** Text of the info tip beside the title; no tip when omitted. */
        tooltip?: string;
        /** Accessible name of the info tip button, already translated. Defaults to the title. */
        tooltipLabel?: string;
        /** Extra classes on the panel card. */
        panelClass?: string;
        /** Tighter body gap for featured panels. */
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);
</script>

<template>
    <Card
        :class="[
            'midfi-surface midfi-surface--panel',
            'flex min-h-[200px] min-w-0 flex-col',
            compact ? 'gap-0' : 'gap-3',
            panelClass,
        ]"
    >
        <div
            v-if="title || subtitle || tooltip || $slots.actions || $slots['header-end']"
            class="flex min-w-0 flex-wrap items-start justify-between gap-2"
            :class="$slots['header-end'] ? 'midfi-phead' : ''"
        >
            <!-- Wraps on the title's 12rem, not on its description's length: the actions drop below only when they
                 truly do not fit beside it, as on a phone. -->
            <div class="min-w-0 flex-1 basis-48">
                <div class="flex min-w-0 items-center gap-1.5">
                    <h3 class="midfi-panel-title truncate">
                        {{ title }}
                        <span
                            v-if="subtitle"
                            class="midfi-panel-sub font-normal"
                            >{{ subtitle }}</span
                        >
                    </h3>
                    <InfoTip
                        v-if="tooltip"
                        :tooltip="tooltip"
                        :label="tooltipLabel ?? title"
                    />
                </div>
                <p v-if="description" class="midfi-panel-desc">
                    {{ description }}
                </p>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <slot name="header-end" />
                <slot name="actions" />
            </div>
        </div>

        <div data-panel-body class="min-w-0 w-full" :class="compact ? 'pt-3' : ''">
            <slot />
        </div>
    </Card>
</template>
