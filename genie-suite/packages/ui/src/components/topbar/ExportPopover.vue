<script setup lang="ts">
import { IconDownload } from '@tabler/icons-vue';
import { useStorage } from '@vueuse/core';
import { computed, ref } from 'vue';
import type { HTMLAttributes } from 'vue';
import type { ExportFormat } from '../../lib/page-export/page-capture';
import type { ExportView } from '../../lib/page-export/use-page-export';
import { cn } from '../../lib/utils';
import { Popover, PopoverContent, PopoverTrigger } from '../popover';
import { Spinner } from '../spinner';
import TopbarTip from './TopbarTip.vue';
import type { ExportText } from './types';

/**
 * Export in the top bar (hi-fi v1.2's popover, the Dashboard's `.bz-ex`; CDP prototype v1.1 `.exbtn`, `wireExport`): a
 * download button opening "Export", "This page only", then View (Current View, or the Default View) and Format (PDF,
 * or Excel, a sheet per card), then Export. No PNG, as v1.2's menu. The last choice is kept in the browser; a format
 * no longer offered (PNG) reads as PDF. The app runs the export (`usePageExport`) and shows this only while its page
 * `offersExport`.
 */
const props = withDefaults(
    defineProps<{
        text: ExportText;
        /** An export is being made: the button spins and waits. */
        busy: boolean;
        /** The top bar's icon-button classes, the app's own. */
        buttonClass?: HTMLAttributes['class'];
        /** The download icon's size: the Dashboard's 16px; the CDP's 18px (prototype v1.1 `.exbtn i`). */
        iconClass?: HTMLAttributes['class'];
    }>(),
    { buttonClass: undefined, iconClass: 'size-4' },
);

const emit = defineEmits<{ export: [choice: { view: ExportView; format: ExportFormat }] }>();

const choice = useStorage<{ view: ExportView; format: ExportFormat }>('genie_export', { view: 'current', format: 'pdf' }, undefined, {
    mergeDefaults: true,
});
const open = ref(false);
// The popover's anchor: under the tooltip's trigger, PopoverTrigger alone does not hand reka-ui an element to place it by.
const trigger = ref<HTMLButtonElement | null>(null);

const views = computed<{ value: ExportView; label: string; note?: string }[]>(() => [
    { value: 'current', label: props.text.currentView },
    { value: 'default', label: props.text.defaultView, note: props.text.defaultViewNote },
]);
const formats = computed<{ value: ExportFormat; label: string }[]>(() => [
    { value: 'pdf', label: 'PDF' },
    { value: 'xlsx', label: props.text.excel },
]);

/** The format chosen, among those offered. */
const chosenFormat = computed<ExportFormat>({
    get: () => (formats.value.some((offered) => offered.value === choice.value.format) ? choice.value.format : 'pdf'),
    set: (next) => {
        choice.value.format = next;
    },
});

function run(): void {
    open.value = false;
    emit('export', { view: choice.value.view, format: chosenFormat.value });
}

const focusRing = 'focus-visible:outline-2 focus-visible:outline-(--beely-blue)';
/** A group's legend, floated so it sits under the hairline instead of breaking it. */
const legend = 'float-left mb-1 w-full pl-2.5 text-[12px] leading-[18px] font-semibold text-(--ink3)';
const row =
    'clear-both flex min-h-9 cursor-pointer items-start gap-2.5 rounded-(--r-inner) px-2.5 py-2 text-[14px] leading-5 font-medium text-(--ink) hover:bg-(--accent-soft) has-checked:font-semibold has-focus-visible:outline-2 has-focus-visible:-outline-offset-2 has-focus-visible:outline-(--beely-blue)';
const radio =
    'mt-0.5 size-4 flex-none cursor-pointer appearance-none rounded-full border-[1.5px] border-(--ink4) bg-(--card-bg) checked:border-[5px] checked:border-(--beely-blue) focus-visible:outline-none';
</script>

<template>
    <Popover v-model:open="open">
        <TopbarTip :text="text.export">
            <PopoverTrigger as-child>
                <button
                    ref="trigger"
                    type="button"
                    :class="buttonClass"
                    :disabled="busy"
                    :aria-busy="busy"
                    :aria-label="text.export"
                    :aria-pressed="open"
                    data-page-export-exclude
                    data-slot="export-button"
                >
                    <Spinner v-if="busy" class="size-4" />
                    <IconDownload v-else :class="iconClass" aria-hidden="true" />
                </button>
            </PopoverTrigger>
        </TopbarTip>
        <PopoverContent
            :reference="trigger ?? undefined"
            align="end"
            :side-offset="8"
            :collision-padding="8"
            class="flex w-[min(302px,calc(100vw-16px))] flex-col gap-3.5 rounded-(--r-card) border-(--line) bg-(--card-bg) p-4 text-(--ink) shadow-(--sh-float)"
            :aria-label="text.export"
            data-slot="export-popover"
        >
            <div>
                <h2 class="text-base leading-6 font-bold text-(--ink)">{{ text.export }}</h2>
                <p class="mt-0.5 text-[12px] leading-[18px] font-medium text-(--ink3)">{{ text.thisPageOnly }}</p>
            </div>

            <fieldset class="min-w-0 border-t border-(--line) pt-3">
                <legend :class="legend">{{ text.view }}</legend>
                <label v-for="view in views" :key="view.value" :class="row">
                    <input v-model="choice.view" type="radio" name="export-view" :value="view.value" :class="radio" />
                    <span class="flex flex-col gap-px">
                        {{ view.label }}
                        <small v-if="view.note" class="text-[12px] leading-[18px] font-medium text-(--ink3)">{{ view.note }}</small>
                    </span>
                </label>
            </fieldset>

            <fieldset class="min-w-0 border-t border-(--line) pt-3">
                <legend :class="legend">{{ text.format }}</legend>
                <label v-for="format in formats" :key="format.value" :class="row">
                    <input v-model="chosenFormat" type="radio" name="export-format" :value="format.value" :class="radio" />
                    <span>{{ format.label }}</span>
                </label>
            </fieldset>

            <button
                type="button"
                :class="
                    cn(
                        'mt-0.5 inline-flex h-10 items-center justify-center rounded-(--r-inner) bg-(--beely-blue) px-4 text-[13px] font-bold text-white hover:bg-[color-mix(in_srgb,var(--beely-blue)_86%,#000)] focus-visible:outline-offset-2 disabled:cursor-default disabled:opacity-60',
                        focusRing,
                    )
                "
                :disabled="busy"
                data-slot="export-go"
                @click="run"
            >
                {{ text.export }}
            </button>
        </PopoverContent>
    </Popover>
</template>
