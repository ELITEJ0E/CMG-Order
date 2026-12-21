<script setup lang="ts">
import { IconBell } from '@tabler/icons-vue';
import ToolPanelFrame from '@/components/layout/ToolPanelFrame.vue';
import { __ } from '@/i18n';

defineEmits<{
    close: [];
}>();
</script>

<template>
    <!-- No source yet: behind pace, outlets not reporting and missing days are still to be decided (hi-fi handoff, Open decisions). -->
    <ToolPanelFrame :title="__('Notifications')" @close="$emit('close')">
        <div class="tool-panel-empty">
            <IconBell class="size-8 text-(--ink4)" aria-hidden="true" />
            <p class="tool-panel-empty-title">
                {{ __('No notifications yet') }}
            </p>
            <p>
                {{
                    __(
                        'Alerts about your outlets and your data will show here.',
                    )
                }}
            </p>
        </div>
    </ToolPanelFrame>
</template>
