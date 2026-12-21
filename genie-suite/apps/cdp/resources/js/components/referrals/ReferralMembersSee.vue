<script setup lang="ts">
import { computed } from 'vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import { referralSeenLines } from '@/referrals';
import type { ReferralSeeInput } from '@/referrals';

/**
 * What Members See of the referral programme (CDP hi-fi v1.0 `referral-rules.html`): the rules as Members read them
 * in the app's Refer a Friend, made from the rules saved or being edited.
 */
const props = defineProps<ReferralSeeInput & { description: string }>();

const lines = computed(() => referralSeenLines(props));
</script>

<template>
    <Panel :title="__('What Members See')" :description="description" panel-class="side-card" level="h3" data-test="members-see">
        <ul class="wms">
            <li v-for="(line, index) in lines" :key="index">
                <template v-if="'bold' in line">{{ line.before }}<b>{{ line.bold }}</b>{{ line.after }}</template>
                <template v-else>{{ line.text }}</template>
            </li>
        </ul>
    </Panel>
</template>
