<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { LocaleOption } from './index';

const props = withDefaults(
    defineProps<{
        locales: readonly LocaleOption[];
        /** Accessible name for the group, already translated by the app. */
        label: string;
        /** Endpoint that stores the chosen locale. */
        action?: string;
    }>(),
    { action: '/locale' },
);

const page = usePage();

const current = computed(() => {
    const raw = page.props.locale;

    return props.locales.find((row) => row.id === raw)?.id ?? 'en';
});

function selectLocale(id: LocaleOption['id']) {
    if (id === current.value) {
        return;
    }

    router.post(props.action, { locale: id });
}
</script>

<template>
    <div class="locale-switch" role="group" :aria-label="label" data-test="locale-switch">
        <button
            v-for="choice in locales"
            :key="choice.id"
            type="button"
            class="locale-switch__choice"
            :class="{ on: choice.id === current }"
            :aria-pressed="choice.id === current"
            :data-test="`locale-${choice.id}`"
            @click="selectLocale(choice.id)"
        >
            {{ choice.label }}
        </button>
    </div>
</template>
