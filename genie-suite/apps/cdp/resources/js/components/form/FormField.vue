<script setup lang="ts">
import { IconAlertCircle } from '@tabler/icons-vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { __ } from '@/i18n';

/**
 * A labelled field (the Pattern Kit's `.fld`): the label, "Optional" when it may be left empty, the control, a hint,
 * and the error under it. The label names the control through `for`; a control of several parts sets `group` and
 * names itself. A `tip` explains the label under a dotted underline (the prototype's `dtip`), in place of a hint.
 */
defineProps<{
    label: string;
    /** The control's id, for the label. */
    for?: string;
    optional?: boolean;
    /** The section's title already names the control: the label stays for screen readers only. */
    bare?: boolean;
    hint?: string;
    /** What the label means, already translated: the label becomes its tooltip. */
    tip?: string;
    error?: string;
}>();
</script>

<template>
    <div class="fld">
        <label v-if="$props.for" class="fld-l" :class="{ 'sr-only': bare }" :for="$props.for">
            <TipLabel v-if="tip" :tip="tip">{{ label }}</TipLabel><template v-else>{{ label }}</template><span v-if="optional" class="fld-opt">{{ __('Optional') }}</span>
        </label>
        <span v-else class="fld-l" :class="{ 'sr-only': bare }">
            <TipLabel v-if="tip" :tip="tip">{{ label }}</TipLabel><template v-else>{{ label }}</template><span v-if="optional" class="fld-opt">{{ __('Optional') }}</span>
        </span>
        <slot />
        <p v-if="hint && !error" class="fld-hint">{{ hint }}</p>
        <p v-if="error" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error }}</p>
    </div>
</template>
