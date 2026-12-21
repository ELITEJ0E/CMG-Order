<script setup lang="ts">
import { TopbarTip } from '@genie/ui/components/topbar';
import { offersExport } from '@genie/ui/lib/page-export';
import { usePage } from '@inertiajs/vue3';
import { IconBell } from '@tabler/icons-vue';
import { computed } from 'vue';
import AskBeelyIcon from '@/components/ask/AskBeelyIcon.vue';
import DataStatusPill from '@/components/layout/DataStatusPill.vue';
import ExportPopover from '@/components/layout/ExportPopover.vue';
import { useToolPanel } from '@/composables/useToolPanel';
import { __ } from '@/i18n';

/**
 * The top bar's right side (hi-fi v0.1 `.u1-tb-r`): the data status, then
 * Notifications, Export and Ask Beely as icon buttons. Notifications and Ask
 * Beely open their tool panel, one at a time; the data status and Export open
 * a popover under the top bar, as the prototype draws them. Ask Beely's
 * button goes while its panel is open (hi-fi v1.2 `.u1-dd.ask[open] >
 * summary`): the panel's own × closes it. Under 861px it leaves the top bar
 * for the floating button at the window's foot (ToolPanelHost), as the
 * prototype's own button moves there.
 *
 * Export shows only on a page of figures (`useExportPage`; not Loyalty's
 * unlock page) and only to a user who may export (`dashboard.export`); the
 * server refuses the Excel export to anyone else. A top bar 600px wide or
 * less has no room for it (`.tb-export`, hifi.css), as v1.2 on a phone.
 */
defineProps<{
    pageTitle: string;
}>();

const { active: activeTool, toggle: toggleTool } = useToolPanel();

const page = usePage();
const showsExport = computed(
    () => offersExport.value && page.props.auth.can.export,
);
</script>

<template>
    <div class="flex items-center gap-0.5" data-page-export-exclude>
        <DataStatusPill class="mr-1" />

        <TopbarTip :text="__('Notifications')">
            <button
                type="button"
                class="tb-ibtn"
                :aria-label="__('Notifications')"
                :aria-pressed="activeTool === 'notifications'"
                @click="toggleTool('notifications')"
            >
                <IconBell class="size-4" aria-hidden="true" />
            </button>
        </TopbarTip>

        <ExportPopover
            v-if="showsExport"
            :page-title="pageTitle"
            button-class="tb-ibtn tb-export"
        />

        <TopbarTip v-if="activeTool !== 'ask'" :text="__('Ask Beely')">
            <button
                type="button"
                class="tb-ibtn tb-ask"
                :aria-label="__('Ask Beely')"
                @click="toggleTool('ask')"
            >
                <AskBeelyIcon />
            </button>
        </TopbarTip>
    </div>
</template>
