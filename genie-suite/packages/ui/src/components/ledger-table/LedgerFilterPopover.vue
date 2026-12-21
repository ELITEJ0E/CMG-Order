<script setup lang="ts">
import { IconFilter, IconFilterFilled } from '@tabler/icons-vue';
import { computed, ref, useId } from 'vue';
import { Button } from '../button';
import { CALENDAR_TEXT } from '../calendar/types';
import { DateField } from '../date-field';
import type { DateFieldText } from '../date-field';
import { Popover, PopoverContent, PopoverTrigger } from '../popover';
import { normaliseFilter } from './filters';
import LedgerTickList from './LedgerTickList.vue';
import type { LedgerColumn, LedgerFilterValue, LedgerLabels } from './types';

/**
 * A column's filter, opened from its header. Everything in it is a draft until Apply (as in the midfi); Cancel,
 * Escape or a click away leaves the list as it was.
 */
const props = defineProps<{
    column: LedgerColumn<never>;
    value: LedgerFilterValue | undefined;
    labels: LedgerLabels;
}>();

const emit = defineEmits<{ apply: [value: LedgerFilterValue | null] }>();

const open = ref(false);
const draft = ref<LedgerFilterValue>({});
const picked = ref<string[]>([]);

function start(isOpen: boolean): void {
    open.value = isOpen;

    if (!isOpen) {
        return;
    }

    const spec = props.column.filter;
    draft.value = { ...(props.value ?? {}) };
    picked.value = spec?.kind === 'oneOf' ? [...(props.value?.oneOf ?? spec.options.map((option) => option.value))] : [];
}

function apply(): void {
    const spec = props.column.filter;

    if (spec) {
        emit('apply', normaliseFilter(spec, { ...draft.value, ...(spec.kind === 'oneOf' ? { oneOf: picked.value } : {}) }));
    }

    open.value = false;
}

const fromId = useId();
const toId = useId();

/** A date field's words with its calendar button named for the field ("Choose a date for From"), so the two are told apart. */
function dateText(field: string): DateFieldText {
    const base = props.labels.dateField ?? { placeholder: 'DD/MM/YYYY', choose: 'Choose a date', calendar: CALENDAR_TEXT };

    return { ...base, choose: props.labels.chooseDateFor ? props.labels.chooseDateFor(field) : `${base.choose} for ${field}` };
}

const fromText = computed(() => dateText(props.labels.from));
const toText = computed(() => dateText(props.labels.to));

const inputClass = 'border-input focus-visible:border-ring focus-visible:ring-ring/50 h-8 w-full min-w-0 rounded-md border bg-transparent px-2 text-sm outline-none focus-visible:ring-3';
</script>

<template>
    <Popover :open="open" @update:open="start">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="text-muted-foreground hover:bg-accent hover:text-foreground inline-flex size-6 shrink-0 items-center justify-center rounded"
                :class="value ? 'bg-primary text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground' : ''"
                :aria-label="labels.filterBy(column.label)"
                :aria-pressed="value !== undefined"
                :data-test="`filter-${column.key}`"
            >
                <IconFilterFilled v-if="value" class="size-3.5" />
                <IconFilter v-else class="size-3.5" />
            </button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-auto min-w-72 max-w-90 px-0 py-2" :data-test="`filter-popover-${column.key}`">
            <form class="flex flex-col gap-2" @submit.prevent="apply">
                <template v-if="column.filter?.kind === 'oneOf'">
                    <label v-if="column.filter.contains" class="text-muted-foreground mx-3 flex flex-col gap-1 text-xs">
                        {{ column.filter.contains.label }}
                        <input v-model="draft.contains" type="search" :class="inputClass" :placeholder="column.filter.contains.placeholder" maxlength="100">
                    </label>
                    <LedgerTickList v-model="picked" :options="column.filter.options" :labels="labels" />
                </template>

                <label v-else-if="column.filter?.kind === 'contains'" class="text-muted-foreground mx-3 flex flex-col gap-1 text-xs">
                    {{ labels.contains }}
                    <input v-model="draft.contains" type="search" :class="inputClass" :placeholder="column.filter.placeholder" maxlength="100" autofocus>
                </label>

                <div v-else-if="column.filter?.kind === 'dates'" class="mx-3 flex gap-2">
                    <div class="text-muted-foreground flex min-w-0 flex-1 flex-col gap-1 text-xs">
                        <label :for="fromId">{{ labels.from }}</label>
                        <DateField :id="fromId" :model-value="draft.from ?? ''" :text="fromText" :input-class="inputClass" class="w-full" @update:model-value="draft.from = $event" />
                    </div>
                    <div class="text-muted-foreground flex min-w-0 flex-1 flex-col gap-1 text-xs">
                        <label :for="toId">{{ labels.to }}</label>
                        <DateField :id="toId" :model-value="draft.to ?? ''" :text="toText" :input-class="inputClass" class="w-full" @update:model-value="draft.to = $event" />
                    </div>
                </div>

                <div v-else-if="column.filter" class="mx-3 flex gap-2">
                    <label class="text-muted-foreground flex flex-1 flex-col gap-1 text-xs">
                        {{ labels.from }}
                        <input v-model="draft.from" type="number" :step="column.filter.kind === 'range' && column.filter.decimals ? '0.01' : '1'" min="0" :class="inputClass">
                    </label>
                    <label class="text-muted-foreground flex flex-1 flex-col gap-1 text-xs">
                        {{ labels.to }}
                        <input v-model="draft.to" type="number" :step="column.filter.kind === 'range' && column.filter.decimals ? '0.01' : '1'" min="0" :class="inputClass">
                    </label>
                </div>

                <div class="flex justify-end gap-2 border-t px-3 pt-2">
                    <Button type="button" variant="outline" size="sm" @click="open = false">{{ labels.cancel }}</Button>
                    <Button type="submit" size="sm" data-test="filter-apply">{{ labels.apply }}</Button>
                </div>
            </form>
        </PopoverContent>
    </Popover>
</template>
