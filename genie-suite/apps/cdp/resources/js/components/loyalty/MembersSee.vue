<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __ } from '@/i18n';
import { membersSee } from '@/loyalty';
import type { ProgrammeRules } from '@/loyalty';

/**
 * What Members See (CDP hi-fi `loyalty-settings.html`): the programme as a Member on each tier reads it, made from the
 * rules, so the edit page's copy follows the form as it changes.
 */
const props = defineProps<{
    rules: ProgrammeRules;
    /** A line under the title, such as when it applies from. */
    description?: string;
    /** Lines after the programme's, for every tier: Loyalty Rules' referral lines (v1.1 `loyalty-settings.html`). */
    more?: string[];
}>();

const tier = ref('0');
const options = computed(() => props.rules.tiers.map((each, index) => ({ value: String(index), label: each.name || __('Tier :n', { n: index + 1 }) })));
const seen = computed(() => {
    const own = membersSee(props.rules, Number(tier.value));

    return { ...own, lines: [...own.lines, ...(props.more ?? [])] };
});
const [before, after] = __('You earn :points for each RM1 you spend.').split(':points');

// A tier removed while it is shown hands over to the one below it.
watch(
    () => props.rules.tiers.length,
    (count) => {
        if (Number(tier.value) >= count) {
            tier.value = String(Math.max(0, count - 1));
        }
    },
);
</script>

<template>
    <Panel :title="__('What Members See')" :description="description" panel-class="side-card" level="h3" data-test="members-see">
        <SegmentedSwitch v-if="rules.enabled && options.length > 1" v-model="tier" :options="options" :aria-label="__('Tier')" />
        <ul class="wms">
            <li v-for="(line, index) in seen.lines" :key="index">
                <template v-if="seen.earn && index === 0">{{ before }}<b>{{ seen.earn }}</b>{{ after }}</template>
                <template v-else>{{ line }}</template>
            </li>
        </ul>
    </Panel>
</template>
