<script setup lang="ts" generic="T extends string">
const model = defineModel<T>({ required: true });

defineProps<{
    label: string;
    options: { value: T; label: string }[];
    ariaLabel?: string;
}>();
</script>

<template>
    <div class="midfi-rankby">
        {{ label }}
        <div class="midfi-segsw" role="group" :aria-label="ariaLabel ?? label">
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                :class="{ on: model === option.value }"
                :aria-pressed="model === option.value"
                @click="model = option.value"
            >
                {{ option.label }}
            </button>
        </div>
    </div>
</template>
