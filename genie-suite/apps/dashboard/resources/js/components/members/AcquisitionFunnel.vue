<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell, textCell } from '@genie/ui/lib/page-export';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';
import { Panel, PanelEmpty, TipLabel } from '@/components/panel';
import { useTileFit } from '@/composables/useTileFit';
import { __ } from '@/i18n';
import { formatNumber, formatPercent } from '@/lib/format';
import type { FunnelStageData } from '@/types/generated/Members';

/**
 * Acquisition Funnel (hi-fi v0.1 `#members`): from every order to the
 * members who redeemed a reward, each stage a centred box narrowing down
 * the card, with the line between two stages saying what share went on.
 * Stages open nothing. In a tile of a set height, the stages that fit show,
 * then Show All (`useTileFit`): on a phone the lines between wrap.
 */
const props = defineProps<{
    stages: FunnelStageData[];
}>();

type Stage = {
    label: string;
    /** The stage's box width, as drawn. */
    width: string;
    tooltip?: string;
    /** The line into this stage: the rate in bold, then its words. */
    into?: string;
};

const STAGES: Record<string, Stage> = {
    guestOrders: {
        label: 'Guest Orders',
        width: '100%',
        tooltip: 'Every order, before a mobile number or email is entered',
    },
    memberOrders: {
        label: 'Member Orders',
        width: '78%',
        into: 'of orders entered mobile or email address',
    },
    uniqueMembers: {
        label: 'Unique Members',
        width: '58%',
        into: 'orders grouped into unique members',
    },
    appUsers: {
        label: 'App Users',
        width: '40%',
        into: 'of members ordered in the app at least once',
    },
    rewardRedeemers: {
        label: 'Reward Redeemers',
        width: '27%',
        into: 'of app users redeemed a reward',
    },
};

const rows = computed(() =>
    props.stages.flatMap((stage) => {
        const drawn = STAGES[stage.key];

        return drawn ? [{ ...stage, ...drawn }] : [];
    }),
);

/**
 * The funnel in the Excel export: a row a stage, its count, then the share
 * that went on into it and what that share is, as the line above it reads.
 */
useExportSection(() =>
    rows.value.length === 0
        ? null
        : {
              columns: [__('Stage'), __('Count'), __('Rate'), ''],
              rows: rows.value.map((row, index) => {
                  const into = index > 0 && row.into;

                  return [
                      textCell(__(row.label)),
                      numberCell(row.value, formatNumber(row.value)),
                      into && row.ratePct !== null
                          ? numberCell(row.ratePct, formatPercent(row.ratePct))
                          : textCell(null),
                      textCell(into ? __(row.into!) : null),
                  ];
              }),
          },
);

const funnel = useTemplateRef<HTMLElement>('funnel');
const { open, collapsible, isMore, toggleOpen } = useTileFit({
    list: funnel,
    button: useTemplateRef<HTMLElement>('showAll'),
    items: '.funnel-stage',
    count: () => rows.value.length,
});
</script>

<template>
    <Panel
        :title="__('Acquisition Funnel')"
        :tooltip="__('Conversion across five customer lifecycle stages')"
    >
        <PanelEmpty
            v-if="rows.length === 0"
            variant="inline"
            :message="__('No orders in this period.')"
        />
        <template v-else>
            <div
                ref="funnel"
                class="funnel"
                role="list"
                :aria-label="__('Acquisition Funnel')"
                :data-shown-all="open && collapsible ? '' : undefined"
            >
                <template v-for="(row, index) in rows" :key="row.key">
                    <p
                        v-if="index > 0 && row.into"
                        class="funnel-into"
                        :data-fit-more="isMore(index) ? '' : undefined"
                    >
                        ↓
                        <b v-if="row.ratePct !== null">{{
                            formatPercent(row.ratePct)
                        }}</b>
                        {{ __(row.into) }}
                    </p>
                    <div
                        class="funnel-stage"
                        role="listitem"
                        :style="{ '--funnel-w': row.width }"
                        :data-fit-more="isMore(index) ? '' : undefined"
                    >
                        <span class="funnel-value">{{
                            formatNumber(row.value)
                        }}</span>
                        <span class="funnel-name">
                            <TipLabel
                                v-if="row.tooltip"
                                :tip="__(row.tooltip)"
                                >{{ __(row.label) }}</TipLabel
                            >
                            <template v-else>{{ __(row.label) }}</template>
                        </span>
                    </div>
                </template>
            </div>
            <button
                v-if="collapsible"
                ref="showAll"
                type="button"
                class="data-tbl-showall"
                :aria-expanded="open"
                @click="toggleOpen"
            >
                {{
                    open
                        ? __('Show Fewer')
                        : __('Show All :count :things', {
                              count: String(rows.length),
                              things: __('Stages'),
                          })
                }}
                <IconChevronDown aria-hidden="true" />
            </button>
        </template>
    </Panel>
</template>
