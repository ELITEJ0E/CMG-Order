<script setup lang="ts">
import { Button } from '@genie/ui/components/button';
import { Popover, PopoverContent, PopoverTrigger } from '@genie/ui/components/popover';
import { Link, usePage } from '@inertiajs/vue3';
import { IconCompass } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import SetupList from '@/components/setup/SetupList.vue';
import { __ } from '@/i18n';
import type { SharedProps } from '@/types/cdp';

/**
 * The top bar's Setup icon (CDP hi-fi `shell.js` `setupPillHtml`, kit v1.2): a ghost icon button with a red dot while
 * setup is not done, opening the Setup Guide's steps. For staff who may take them all. Once every step is done the
 * icon is not drawn; a step finished in the popover shows Beely's congratulations until the popover closes.
 */
const page = usePage<SharedProps>();

const steps = computed(() => page.props.setup ?? []);
const done = computed(() => steps.value.filter((step) => step.done).length);
const allDone = computed(() => steps.value.length > 0 && done.value === steps.value.length);

const open = ref(false);
/** Kept while the popover is open, so finishing the last step there does not pull it away. */
const shown = ref(!allDone.value);

watch([allDone, open], () => {
    shown.value = !allDone.value || open.value;
});

const label = computed(() => __('Setup guide (:done of :total)', { done: done.value, total: steps.value.length }));
</script>

<template>
    <Popover v-if="steps.length > 0 && shown" v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="setup-btn grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink3) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue)"
                :aria-label="label"
                :title="label"
                data-test="setup-button"
            >
                <IconCompass class="size-4" aria-hidden="true" />
                <span v-if="!allDone" class="setup-btn-dot" aria-hidden="true" />
            </button>
        </PopoverTrigger>
        <PopoverContent align="end" :side-offset="8" :collision-padding="12" class="setup-pop" :aria-label="__('Setup Guide')" data-test="setup-popover">
            <SetupList :steps="steps" />
            <div class="sp-foot">
                <Link href="/setup" class="sp-page-link" data-test="setup-page-link" @click="open = false">{{ __('Open the Setup Guide') }}</Link>
                <Button variant="outline" size="sm" @click="open = false">{{ __('Done') }}</Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
