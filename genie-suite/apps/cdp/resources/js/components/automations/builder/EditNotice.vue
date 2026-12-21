<script setup lang="ts">
import { IconInfoCircle } from '@tabler/icons-vue';
import { inject } from 'vue';
import { AUTOMATION_BUILDER } from '@/automationBuilder';
import { __ } from '@/i18n';

/** Over Trigger and Review when editing (`editNotice`): what saving changes, and what it leaves as it was. */
const { page } = inject(AUTOMATION_BUILDER)!;
</script>

<template>
    <p v-if="page.editing" class="form-note m-0" data-test="edit-notice">
        <IconInfoCircle aria-hidden="true" />
        <span>
            <b>{{ __('Editing :name.', { name: page.editing.name }) }}</b>
            {{ __('Changes apply to the next member it sends to. Messages already sent stay as they were.') }}
        </span>
    </p>
</template>
