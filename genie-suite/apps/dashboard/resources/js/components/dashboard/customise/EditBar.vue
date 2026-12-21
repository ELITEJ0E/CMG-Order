<script setup lang="ts">
import { Button } from '@genie/ui/components/button';
import { IconLayoutDashboard, IconPlus } from '@tabler/icons-vue';
import { useElementSize, useWindowSize } from '@vueuse/core';
import { computed, ref } from 'vue';
import { __ } from '@/i18n';

/**
 * Customise's edit bar (the prototype's `.bz-editbar`), pinned over My
 * Dashboard while it is edited: what the mode is, then Add Cards, Reset to
 * Default, Cancel and Done (HITL 47 a).
 *
 * It pins only while it is short beside the screen: at most an eighth of the
 * screen's height. Where its buttons wrap under the words on a short or
 * narrow screen (a phone, 152px of 844), pinned it would hide too much of
 * the board, so it scrolls with the page, as the prototype's phone bar does.
 */
const emit = defineEmits<{
    add: [];
    reset: [];
    cancel: [];
    done: [];
}>();

const bar = ref<HTMLElement | null>(null);
const { height } = useElementSize(bar, undefined, { box: 'border-box' });
const { height: screenHeight } = useWindowSize();
const pinned = computed(() => height.value <= screenHeight.value / 8);
</script>

<template>
    <div
        ref="bar"
        class="customise-bar"
        :class="{ 'customise-bar--pinned': pinned }"
        data-customise-bar
        role="region"
        :aria-label="__('Customise My Dashboard')"
    >
        <div class="customise-bar__lead">
            <span class="customise-bar__icon" aria-hidden="true">
                <IconLayoutDashboard :size="18" :stroke-width="1.75" />
            </span>
            <span class="customise-bar__text">
                <b>{{ __('Customising My Dashboard') }}</b>
                <span>
                    {{
                        __(
                            'Drag a card to move it. Use ⋯ for more, × to remove it.',
                        )
                    }}
                </span>
            </span>
        </div>
        <div class="customise-bar__actions">
            <Button
                type="button"
                size="sm"
                variant="outline"
                class="customise-bar__button customise-bar__button--add"
                data-customise-add
                @click="emit('add')"
            >
                <IconPlus :stroke-width="2" />
                {{ __('Add Cards') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="ghost"
                class="customise-bar__button"
                data-customise-reset
                @click="emit('reset')"
            >
                {{ __('Reset to Default') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="ghost"
                class="customise-bar__button"
                data-customise-cancel
                @click="emit('cancel')"
            >
                {{ __('Cancel') }}
            </Button>
            <Button
                type="button"
                size="sm"
                class="customise-bar__button customise-bar__button--done"
                data-customise-done
                @click="emit('done')"
            >
                {{ __('Done') }}
            </Button>
        </div>
    </div>
</template>

<style scoped>
.customise-bar {
    position: relative;
    z-index: 30;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 12px 10px 14px;
    border: 1px solid var(--card-line);
    border-radius: 12px;
    background: var(--card);
    box-shadow: var(--el-float);
}

/* Under the page's pinned filter bar (PageFilters sets --pin-top). */
.customise-bar--pinned {
    position: sticky;
    top: calc(var(--pin-top, 0px) + var(--sp-2));
}

.customise-bar__lead {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 10px;
}

.customise-bar__icon {
    display: inline-flex;
    flex: none;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: var(--r-inner);
    background: var(--accent-soft);
    color: var(--beely-blue);
}

.customise-bar__text {
    display: flex;
    min-width: 0;
    flex-direction: column;
    line-height: 1.3;
}

.customise-bar__text b {
    font-size: var(--fs-sm);
    font-weight: var(--fw-semibold);
    color: var(--ink);
}

.customise-bar__text span {
    font-size: var(--fs-xs);
    font-weight: var(--fw-medium);
    color: var(--ink3);
}

.customise-bar__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}

.customise-bar__button {
    height: 32px;
    padding: 0 14px;
    border-radius: 6px;
    font-size: var(--fs-sm);
    font-weight: var(--fw-semibold);
    color: var(--ink2);
}

.customise-bar__button--add {
    gap: 6px;
    border-color: var(--line);
    background: var(--card);
    box-shadow: none;
    font-weight: var(--fw-bold);
    color: var(--ink);
}

.customise-bar__button--add:hover {
    background: var(--accent-soft);
}

.customise-bar__button--done {
    border: 1px solid var(--beely-blue);
    background: var(--beely-blue);
    font-weight: var(--fw-bold);
    color: #fff;
}

.customise-bar__button--done:hover {
    background: color-mix(in srgb, var(--beely-blue) 88%, #000);
}
</style>
