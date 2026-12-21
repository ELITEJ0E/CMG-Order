<script setup lang="ts">
import { IconColumns3 } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { Button } from '../button';
import { Popover, PopoverContent, PopoverTrigger } from '../popover';
import LedgerTickList from './LedgerTickList.vue';
import type { LedgerColumn, LedgerLabels } from './types';

/**
 * Edit Columns: the same tick-list over the table's columns. A draft until Apply; Reset to Default drafts the default
 * set. Applying no columns is allowed, and the table then says so.
 */
const props = defineProps<{
    columns: LedgerColumn<never>[];
    defaults: string[];
    labels: LedgerLabels;
}>();

const visible = defineModel<string[]>({ required: true });
const open = ref(false);
const draft = ref<string[]>([]);
const options = computed(() => props.columns.map((column) => ({ value: column.key, label: column.label })));

function start(isOpen: boolean): void {
    open.value = isOpen;
    draft.value = [...visible.value];
}

function apply(): void {
    // In the table's own order, whatever order they were ticked in.
    visible.value = props.columns.map((column) => column.key).filter((key) => draft.value.includes(key));
    open.value = false;
}
</script>

<template>
    <Popover :open="open" @update:open="start">
        <PopoverTrigger as-child>
            <Button variant="outline" size="sm" data-test="edit-columns"><IconColumns3 />{{ labels.editColumns }}</Button>
        </PopoverTrigger>
        <PopoverContent align="end" class="w-72 px-0 py-2" data-test="columns-popover">
            <LedgerTickList v-model="draft" :options="options" :labels="labels" />
            <div class="mt-2 flex gap-2 border-t px-3 pt-2">
                <Button variant="outline" size="sm" @click="draft = [...defaults]">{{ labels.resetColumns }}</Button>
                <span class="flex-1" />
                <Button variant="outline" size="sm" @click="open = false">{{ labels.cancel }}</Button>
                <Button size="sm" data-test="columns-apply" @click="apply">{{ labels.apply }}</Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
