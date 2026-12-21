<script setup lang="ts">
import { computed, inject } from 'vue';
import { BUILDER, PLACES, placeLabel } from '@/campaignBuilder';
import ChoiceChips from '@/components/form/ChoiceChips.vue';
import DateField from '@/components/form/DateField.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import { __ } from '@/i18n';

/**
 * Step 4 of a self-promote Campaign, Where (`stepWhere`): where staff will share the voucher outside the CDP, the dates
 * it runs, and what promoting it costs, which can be added later on the Campaign's page. Nothing is messaged.
 */
const { plan, page, error } = inject(BUILDER)!;

const placeOptions = computed(() => PLACES.map((place) => ({ value: place, label: placeLabel(place) })));
</script>

<template>
    <FormSection :title="__('Where You Will Promote It')" :description="__('Tracks where you share this voucher outside Beely.')">
        <FormField :label="__('Places')" :error="error('places')">
            <ChoiceChips v-model="plan.places" :options="placeOptions" :label="__('Where you will promote it')" :invalid="!!error('places')" test-id="place" />
        </FormField>
    </FormSection>

    <FormSection :title="__('Dates')">
        <div class="wrow">
            <FormField :label="__('Starts')" for="starts-on" :error="error('starts_on')">
                <DateField id="starts-on" :label="__('Starts')" v-model="plan.starts_on" :min="page.editing?.started ? null : page.today" :disabled="page.editing?.started" data-test="starts-on" />
            </FormField>
            <FormField :label="__('Ends')" for="ends-on" :error="error('ends_on')">
                <DateField id="ends-on" :label="__('Ends')" v-model="plan.ends_on" :min="plan.starts_on ?? page.today" data-test="ends-on" />
            </FormField>
        </div>
    </FormSection>

    <FormSection :title="__('Promotion Spend')" :description="__('Influencer fees, boosted posts, printing. You can add it later on the campaign\'s page.')">
        <FormField :label="__('Promotion spend')" for="promotion-spend" optional :error="error('promotion_spend')">
            <span class="spend">
                <span class="text-(--ink3)">RM</span>
                <input id="promotion-spend" :value="plan.promotion_spend ?? ''"
                    class="inp w-44!"
                    @input="plan.promotion_spend = ($event.target as HTMLInputElement).value || null" type="number" min="0" step="50" placeholder="0" inputmode="decimal" data-test="promotion-spend" />
            </span>
        </FormField>
    </FormSection>
</template>
