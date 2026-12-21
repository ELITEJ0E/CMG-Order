<script setup lang="ts">
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@genie/ui/components/dropdown-menu';
import { IconDots, IconGripVertical, IconX } from '@tabler/icons-vue';
import { computed } from 'vue';
import { __ } from '@/i18n';
import type { CardDefinitionData } from '@/types/generated/Cards';
import BlockSketch from './BlockSketch.vue';
import { KIND_LABELS, sketchOf } from './board';

/**
 * One card on Customise's board (the prototype's `.bz-eb`): its name, its
 * kind and a grey sketch, at the card's place and size scaled down. ⋯ opens
 * Move to Top, Up, Down, to Bottom and Remove; × removes it. Moving it by
 * drag or keyboard is the board's.
 */
const props = defineProps<{
    card: CardDefinitionData;
    /** Its place on the board, from 0. */
    index: number;
    /** The cards on the board. */
    count: number;
    /** Narrower than 150px at the board's scale: a smaller name. */
    narrow?: boolean;
    /** 90px or taller at the board's scale: the kind shows under the name. */
    tall?: boolean;
    /** Under 40px at the board's scale: no sketch. */
    mini?: boolean;
    /** Being dragged: its place shows as a dashed slot. */
    placeholder?: boolean;
    /** Picked up from the keyboard, or just moved: outlined. */
    marked?: boolean;
    /** The copy that follows the pointer. */
    lifted?: boolean;
}>();

const menuOpen = defineModel<boolean>('menuOpen', { default: false });

const emit = defineEmits<{
    move: [index: number];
    remove: [];
}>();

const name = computed(() => __(props.card.title));
const kind = computed(() => __(KIND_LABELS[props.card.kind]));
const first = computed(() => props.index <= 0);
const last = computed(() => props.index >= props.count - 1);
</script>

<template>
    <div
        class="edit-block"
        :class="{
            'edit-block--narrow': narrow,
            'edit-block--tall': tall,
            'edit-block--mini': mini,
            'edit-block--placeholder': placeholder,
            'edit-block--marked': marked,
            'edit-block--lifted': lifted,
        }"
        :data-card-id="lifted ? undefined : card.id"
    >
        <span class="edit-block__head">
            <span class="edit-block__grip" data-block-grip aria-hidden="true">
                <IconGripVertical :size="12" :stroke-width="2" />
            </span>
            <span class="edit-block__title" :title="name">
                <b class="edit-block__name">{{ name }}</b>
                <span class="edit-block__kind">{{ kind }}</span>
            </span>
        </span>
        <span v-if="!mini" class="edit-block__sketch">
            <BlockSketch
                :sketch="sketchOf(card)"
                :seed="card.id"
                :compact="!tall"
            />
        </span>
        <span
            v-if="!lifted"
            class="edit-block__actions"
            :class="{ 'edit-block__actions--open': menuOpen }"
        >
            <DropdownMenu v-model:open="menuOpen" :modal="false">
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        class="edit-block__button"
                        data-block-more
                        :aria-label="__('More for :card', { card: name })"
                    >
                        <IconDots :size="16" :stroke-width="2" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="edit-block__menu">
                    <DropdownMenuItem
                        :disabled="first"
                        @select="emit('move', 0)"
                    >
                        {{ __('Move to Top') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        :disabled="first"
                        @select="emit('move', index - 1)"
                    >
                        {{ __('Move Up') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        :disabled="last"
                        @select="emit('move', index + 1)"
                    >
                        {{ __('Move Down') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        :disabled="last"
                        @select="emit('move', count - 1)"
                    >
                        {{ __('Move to Bottom') }}
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        variant="destructive"
                        @select="emit('remove')"
                    >
                        {{ __('Remove') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <button
                type="button"
                class="edit-block__button edit-block__button--remove"
                data-block-remove
                :aria-label="__('Remove :card', { card: name })"
                @click="emit('remove')"
            >
                <IconX :size="14" :stroke-width="2" />
            </button>
        </span>
    </div>
</template>

<style scoped>
.edit-block {
    position: absolute;
    z-index: 1;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 8px;
    border: 1px solid var(--grid);
    border-radius: 12px;
    background: var(--card);
    cursor: grab;
    touch-action: auto;
    transition:
        left 180ms ease,
        top 180ms ease,
        width 180ms ease,
        height 180ms ease,
        border-color 150ms,
        box-shadow 150ms;
}

.edit-block:hover {
    border-color: color-mix(in srgb, var(--beely-blue) 45%, transparent);
}

.edit-block:focus-visible {
    outline: 2px solid var(--beely-blue);
    outline-offset: 2px;
}

.edit-block--marked {
    border-color: var(--beely-blue);
    box-shadow: 0 0 0 3px rgb(6 0 236 / 14%);
}

.edit-block--placeholder {
    border: 1.5px dashed color-mix(in srgb, var(--beely-blue) 50%, transparent);
    background: color-mix(in srgb, var(--beely-blue) 5%, #fff);
    box-shadow: none;
}

.edit-block--placeholder > * {
    visibility: hidden;
}

.edit-block--lifted {
    position: fixed;
    top: 0;
    left: 0;
    z-index: 1000;
    border-color: var(--beely-blue);
    pointer-events: none;
    transform-origin: top left;
    transition:
        transform 120ms cubic-bezier(0.2, 0.7, 0.3, 1),
        box-shadow 120ms;
    box-shadow: var(--el-modal);
}

.edit-block__head {
    display: flex;
    min-width: 0;
    flex: none;
    align-items: flex-start;
    gap: 4px;
}

.edit-block__grip {
    position: relative;
    display: inline-flex;
    flex: none;
    padding: 2px 0;
    color: var(--ink3);
    cursor: grab;
    touch-action: none;
}

/*
 * A finger drags only by the grip, so it answers well past the 12px icon: to
 * the block's corner and 12px beyond the icon (about 32 by 36), over the
 * title's first letters, which take no press of their own (WCAG 2.5.8).
 */
.edit-block__grip::before {
    position: absolute;
    inset: -12px;
    content: '';
}

.edit-block--lifted .edit-block__grip {
    color: var(--beely-blue);
}

.edit-block__title {
    display: flex;
    min-width: 0;
    flex: 1 1 auto;
    flex-direction: column;
}

.edit-block__name {
    display: -webkit-box;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    font-size: var(--fs-md);
    font-weight: var(--fw-semibold);
    line-height: var(--lh-md);
    color: var(--ink);
}

.edit-block__kind {
    font-size: var(--fs-xs);
    font-weight: var(--fw-medium);
    line-height: var(--lh-xs);
    color: var(--ink3);
}

.edit-block:not(.edit-block--tall) .edit-block__kind {
    display: none;
}

.edit-block:not(.edit-block--tall) .edit-block__name {
    font-size: var(--fs-sm);
    line-height: var(--lh-sm);
}

.edit-block--narrow .edit-block__name {
    -webkit-line-clamp: 3;
    line-clamp: 3;
}

.edit-block--narrow:not(.edit-block--tall) .edit-block__name {
    font-size: var(--fs-xs);
    line-height: var(--lh-xs);
}

.edit-block__sketch {
    display: flex;
    min-height: 0;
    flex: 1 1 auto;
    overflow: hidden;
    margin-top: 8px;
    pointer-events: none;
}

.edit-block__actions {
    position: absolute;
    top: 4px;
    right: 4px;
    display: flex;
    gap: 2px;
    border-radius: 8px;
    background: var(--card);
    box-shadow: -10px 0 10px -2px var(--card);
    opacity: 0;
    pointer-events: none;
    transition: opacity 150ms;
}

.edit-block:is(:hover, :focus-within) .edit-block__actions,
.edit-block__actions--open {
    opacity: 1;
    pointer-events: auto;
}

.edit-block--placeholder .edit-block__actions {
    opacity: 0;
}

@media (hover: none) {
    .edit-block__actions {
        opacity: 1;
        pointer-events: auto;
    }

    .edit-block--narrow .edit-block__actions {
        opacity: 0;
        pointer-events: none;
    }

    .edit-block--narrow:focus-within .edit-block__actions {
        opacity: 1;
        pointer-events: auto;
    }
}

.edit-block__button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--ink3);
    cursor: pointer;
}

.edit-block__button:hover,
.edit-block__button[aria-expanded='true'] {
    background: var(--accent-soft);
    color: var(--ink);
}

.edit-block__button--remove:hover {
    color: var(--st-down-ink);
}

.edit-block__button:focus-visible {
    outline: 2px solid var(--beely-blue);
    outline-offset: 1px;
}

@media (prefers-reduced-motion: reduce) {
    .edit-block,
    .edit-block--lifted {
        transition: none;
    }
}
</style>

<style>
/* The ⋯ menu, portalled out of the block (the prototype's `.bz-mmenu`). */
.edit-block__menu {
    min-width: 176px;
    padding: 4px;
    border-color: var(--card-line);
    border-radius: 10px;
    box-shadow: var(--el-float);
}

.edit-block__menu [data-slot='dropdown-menu-item'] {
    padding: 8px 10px;
    border-radius: 6px;
    font-size: var(--fs-sm);
}

.edit-block__menu [data-variant='destructive'] {
    color: var(--st-down-ink);
}
</style>
