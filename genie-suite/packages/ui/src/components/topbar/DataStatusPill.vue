<script setup lang="ts">
import { IconRefresh } from '@tabler/icons-vue';
import { ref } from 'vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '../../lib/utils';
import { Popover, PopoverContent, PopoverTrigger } from '../popover';
import DataStatusSection from './DataStatusSection.vue';
import TopbarTip from './TopbarTip.vue';
import { DataStatusLine } from './types';
import type { DataStatusText } from './types';

/**
 * The data status in the top bar (hi-fi v0.1 `.u1-ds`, v1.2; CDP prototype v1.1 `.tb-ds`): a green dot and when the
 * data was last refreshed, opening Data Status, and Sync joined at its right end. Data Status holds the last sync, to
 * the second, with Sync Now; the app adds its own sections after it (the slot), such as Missing Data. The app runs the
 * Sync (`createDataSync`) and passes its words.
 */
const props = withDefaults(
    defineProps<{
        text: DataStatusText;
        syncing: boolean;
        /** A grey line under the last sync's moment, such as the day the figures are as of. */
        syncedNote?: string | null;
        /** Where the words give way to the dot alone: the Dashboard's under 640px. */
        wordsClass?: HTMLAttributes['class'];
        /** The popover's width: the Dashboard's 360px; the CDP's is 298px (prototype v1.1 `.syncpop`). */
        popoverClass?: HTMLAttributes['class'];
    }>(),
    { syncedNote: null, wordsClass: 'max-sm:sr-only', popoverClass: 'w-[min(360px,calc(100vw-32px))]' },
);

const emit = defineEmits<{ sync: [] }>();

defineSlots<{ default?: () => unknown }>();

// The popover's anchor: under the tooltip's trigger, PopoverTrigger alone does not hand reka-ui an element to place it by.
const trigger = ref<HTMLButtonElement | null>(null);

const focusRing = 'focus-visible:outline-2 focus-visible:outline-(--beely-blue)';
</script>

<template>
    <div
        class="flex h-[26px] shrink-0 items-center rounded-(--r-pill) border border-(--line) bg-(--card-bg) text-[12px] leading-none font-semibold text-(--ink2)"
        :aria-busy="syncing"
        data-page-export-exclude
        data-slot="data-status"
    >
        <Popover>
            <TopbarTip :text="text.hint">
                <PopoverTrigger as-child>
                    <button
                        ref="trigger"
                        type="button"
                        :class="
                            cn(
                                'flex h-full items-center rounded-l-(--r-pill) pr-2 pl-[9px] transition-colors hover:bg-(--accent-soft) data-[state=open]:bg-(--accent-soft)',
                                focusRing,
                            )
                        "
                        :aria-label="text.label"
                        data-slot="data-status-words"
                    >
                        <span class="size-2 shrink-0 rounded-full bg-(--good)" aria-hidden="true" />
                        <span :class="cn('ml-[5px] whitespace-nowrap', props.wordsClass)" aria-hidden="true">{{ text.words }}</span>
                    </button>
                </PopoverTrigger>
            </TopbarTip>
            <PopoverContent
                :reference="trigger ?? undefined"
                align="end"
                :side-offset="8"
                :class="cn('rounded-(--r-card) border-(--line) bg-(--card-bg) p-0 text-(--ink) shadow-(--sh-float)', props.popoverClass)"
                :aria-label="text.title"
                data-slot="data-status-popover"
            >
                <DataStatusSection :heading="text.lastSynced">
                    <p :class="DataStatusLine">{{ text.synced }}</p>
                    <p v-if="syncedNote" :class="DataStatusLine">{{ syncedNote }}</p>
                    <button
                        type="button"
                        :class="
                            cn(
                                'inline-flex h-(--ctrl-h) items-center gap-(--sp-2) rounded-(--r-inner) border border-(--line) bg-(--card-bg) px-(--sp-3) text-(length:--t-cap) font-(--fw-semibold) text-(--ink) hover:bg-(--accent-soft) disabled:cursor-default disabled:opacity-60',
                                'focus-visible:outline-offset-2',
                                focusRing,
                            )
                        "
                        :disabled="syncing"
                        :aria-busy="syncing"
                        data-slot="data-status-sync-now"
                        @click="emit('sync')"
                    >
                        <IconRefresh class="size-4" :class="{ 'animate-spin': syncing }" aria-hidden="true" />
                        {{ syncing ? text.syncing : text.syncNow }}
                    </button>
                </DataStatusSection>
                <slot />
            </PopoverContent>
        </Popover>
        <TopbarTip :text="text.syncHint">
            <button
                type="button"
                :class="
                    cn(
                        'grid h-full w-[26px] shrink-0 place-items-center rounded-r-(--r-pill) border-l border-(--line) text-(--ink3) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) disabled:cursor-default disabled:hover:bg-transparent',
                        focusRing,
                    )
                "
                :disabled="syncing"
                :aria-busy="syncing"
                :aria-label="text.syncLabel"
                data-slot="data-status-sync"
                @click="emit('sync')"
            >
                <IconRefresh class="size-[13px]" :class="{ 'animate-spin': syncing }" aria-hidden="true" />
            </button>
        </TopbarTip>
    </div>
</template>
