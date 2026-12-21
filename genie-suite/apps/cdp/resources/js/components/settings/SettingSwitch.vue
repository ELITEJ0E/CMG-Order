<script setup lang="ts">
import { Switch } from '@genie/ui/components/switch';
import { __ } from '@/i18n';

/**
 * A view section's instant switch (CDP prototype v1.1 `shell.js` `BK.sw`, Settings Rules S4): the switch with On or Off
 * beside it. Changing it saves at once; the page saves it and toasts what changed, with Undo (`switchToast`). Attributes
 * (a `data-test`) go on the switch itself.
 */
defineOptions({ inheritAttrs: false });

defineProps<{
    /** What the switch turns on, for a screen reader: "Preselected in Send Test for Aina". */
    name: string;
    disabled?: boolean;
}>();

const on = defineModel<boolean>({ required: true });
</script>

<template>
    <span class="vsw">
        <span class="vsw-w" aria-hidden="true">{{ on ? __('On') : __('Off') }}</span>
        <Switch v-bind="$attrs" v-model="on" :aria-label="name" :disabled="disabled" />
    </span>
</template>
