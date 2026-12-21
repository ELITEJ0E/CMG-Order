<script setup lang="ts">
withDefaults(
    defineProps<{
        searchPlaceholder?: string;
        countLabel?: string;
        endLabel?: string;
        showSearch?: boolean;
        searchModel?: string;
    }>(),
    {
        searchPlaceholder: 'Search…',
        showSearch: true,
        searchModel: '',
    },
);

const emit = defineEmits<{
    'update:searchModel': [value: string];
}>();

function onSearchInput(event: Event) {
    const value = (event.target as HTMLInputElement).value;
    emit('update:searchModel', value);
}
</script>

<template>
    <div class="midfi-dt-shell">
        <div v-if="showSearch || countLabel" class="midfi-dt-controls">
            <input
                v-if="showSearch"
                type="search"
                class="midfi-dt-search"
                :placeholder="searchPlaceholder"
                :value="searchModel"
                @input="onSearchInput"
            />
            <div v-if="countLabel" class="midfi-dt-count">
                {{ countLabel }}
            </div>
        </div>

        <slot />

        <div v-if="endLabel" class="midfi-dt-end">
            {{ endLabel }}
        </div>
    </div>
</template>
