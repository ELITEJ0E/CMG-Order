<script setup lang="ts">
import { IconLayoutDashboard } from '@tabler/icons-vue';
import { useResizeObserver } from '@vueuse/core';
import { onMounted, ref, shallowRef } from 'vue';
import { __ } from '@/i18n';

/**
 * Customise on My Dashboard (the prototype's `.bz-cust summary`), which
 * opens edit mode. Where the top bar has room for it beside the whole page
 * title, it is a pill there, drawn into the shell's `#page-title-end`
 * (AppLayout), so it sits by the title the shell owns while the page owns
 * what it does. Where it hasn't (a phone), it is a button on a row of its
 * own where the page places it, under the filters (the prototype's
 * `.u1-cust-row`), rather than squeezing the title to nothing.
 *
 * Room, not the window's width: the bar's own free space is measured, so the
 * sidebar, the title's language and the tools at the right all count.
 */
const emit = defineEmits<{ open: [] }>();

const inBar = ref(true);
const button = ref<HTMLElement | null>(null);
const watched = shallowRef<HTMLElement[]>([]);

/** The pill's width in the bar, kept from when it was last there. */
let pillWidth = 0;

/**
 * The shell draws the title before the slot and the tools after it. The
 * space between the end of the whole title (its `scrollWidth`, truncated or
 * not) and the tools doesn't depend on where the pill is, so the choice
 * can't flip back and forth.
 */
function measure(): void {
    const target = document.getElementById('page-title-end');
    const bar = target?.parentElement;
    const title = target?.previousElementSibling;
    const tools = target?.nextElementSibling;

    if (!bar || !title || !tools) {
        inBar.value = true;

        return;
    }

    if (inBar.value && button.value) {
        pillWidth = button.value.offsetWidth;
    }

    const gap = parseFloat(getComputedStyle(bar).columnGap) || 0;
    const free =
        tools.getBoundingClientRect().left -
        (title.getBoundingClientRect().left + title.scrollWidth);

    inBar.value = free >= pillWidth + 2 * gap;
}

onMounted(() => {
    const target = document.getElementById('page-title-end');
    const tools = target?.nextElementSibling;

    watched.value = [target?.parentElement, tools].filter(
        (element): element is HTMLElement => element instanceof HTMLElement,
    );
});

useResizeObserver(watched, measure);
</script>

<template>
    <Teleport defer to="#page-title-end" :disabled="!inBar">
        <div :class="inBar ? 'contents' : 'customise-row'">
            <button
                ref="button"
                type="button"
                :class="inBar ? 'customise-pill' : 'customise-button'"
                data-customise-open
                :aria-label="__('Customise My Dashboard')"
                @click="emit('open')"
            >
                <IconLayoutDashboard
                    v-if="inBar"
                    :size="14"
                    :stroke-width="2"
                />
                {{ __('Customise') }}
            </button>
        </div>
    </Teleport>
</template>

<style scoped>
.customise-pill {
    display: inline-flex;
    flex: none;
    align-items: center;
    gap: 5px;
    height: 26px;
    padding: 0 10px 0 8px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: var(--card);
    font-size: var(--fs-xs);
    font-weight: var(--fw-semibold);
    line-height: 1;
    color: var(--ink2);
    cursor: pointer;
    transition:
        border-color 150ms,
        color 150ms;
}

.customise-pill:hover {
    border-color: color-mix(in srgb, var(--beely-blue) 45%, transparent);
    color: var(--ink);
}

.customise-row {
    display: flex;
    justify-content: flex-end;
    /* 16px to the first card with the page's 12px gap, as the prototype's. */
    margin-bottom: 4px;
}

.customise-button {
    display: inline-flex;
    align-items: center;
    height: 36px;
    padding: 0 12px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--card);
    font-size: var(--fs-sm);
    font-weight: var(--fw-semibold);
    color: var(--ink);
    cursor: pointer;
    transition: background 150ms;
}

.customise-button:hover {
    background: var(--accent-soft);
}

.customise-pill:focus-visible,
.customise-button:focus-visible {
    outline: 2px solid var(--beely-blue);
    outline-offset: 2px;
}
</style>
