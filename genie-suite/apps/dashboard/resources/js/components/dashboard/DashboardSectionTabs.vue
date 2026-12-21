<script setup lang="ts">
import { Tabs, TabsList, TabsTrigger } from '@genie/ui/components/tabs';
import type { AcceptableValue } from 'reka-ui';

const props = defineProps<{
    tabs: { id: string; label: string }[];
    modelValue: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

function onUpdate(value: AcceptableValue) {
    if (value == null) {
        return;
    }

    emit('update:modelValue', String(value));
}
</script>

<template>
    <Tabs
        :model-value="props.modelValue"
        class="midfi-tabs w-fit"
        @update:model-value="onUpdate"
    >
        <TabsList>
            <TabsTrigger
                v-for="tab in props.tabs"
                :key="tab.id"
                :value="tab.id"
            >
                {{ tab.label }}
            </TabsTrigger>
        </TabsList>
    </Tabs>
</template>
