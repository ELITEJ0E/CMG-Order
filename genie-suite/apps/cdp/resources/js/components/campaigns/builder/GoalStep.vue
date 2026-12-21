<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconInfoCircle } from '@tabler/icons-vue';
import { computed, inject } from 'vue';
import { BUILDER, coverWhenText, DAYPARTS, DAYS, dayLabel, daypartLabel, daysText, defaultName, FESTIVALS, goalOf, judgedOn, OCCASIONS, quietHoursText } from '@/campaignBuilder';
import { momentText } from '@/campaignPage';
import ChoiceChips from '@/components/form/ChoiceChips.vue';
import DateField from '@/components/form/DateField.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatLongDate } from '@/i18n';
import { clockText } from '@/messaging';

/**
 * Step 1, Goal (`stepGoal`): the goal with what it tracks and Change goal, the name, and the goal's own choices: a quiet
 * time's dayparts or hours and its days, the outlet to boost, the festival; any other goal may tag an occasion. Opened
 * by Edit, it says from when the changes apply, and the goal stays. An Automation that is on and already messages the
 * goal's members is named first, with Edit it or Create One-Off Campaign (v1.1 L272); after Change goal, what was kept
 * from before, with Start fresh.
 */
const emit = defineEmits<{ changeGoal: [] }>();
const { plan, page, error, nameEdited, kept, freshGoal, oneOff } = inject(BUILDER)!;

const goal = computed(() => goalOf(plan.goal));
const details = plan.details;

const custom = computed({
    get: () => (details.hours_from !== null || details.hours_to !== null ? 'custom' : 'dayparts'),
    set: (mode: 'custom' | 'dayparts') => {
        if (mode === 'custom') {
            details.dayparts = [];
            details.hours_from = details.hours_from ?? '15:00';
            details.hours_to = details.hours_to ?? '17:00';
        } else {
            details.hours_from = null;
            details.hours_to = null;
            details.dayparts = details.dayparts.length ? details.dayparts : ['tea'];
        }
    },
});

function toggleDaypart(key: string): void {
    details.dayparts = DAYPARTS.map((one) => one.key).filter((one) => (one === key ? !details.dayparts.includes(key) : details.dayparts.includes(one)));
    rename();
}

const HALF_HOURS = Array.from({ length: 37 }, (_, index) => {
    const minutes = 360 + index * 30;
    const time = `${String(Math.floor(minutes / 60) % 24).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

    return { value: time, label: clockText(time) };
});

const festival = computed({
    get: () => (details.festival_other ? 'other' : (details.festival ?? '')),
    set: (value: string) => {
        details.festival_other = value === 'other';
        details.festival = value === 'other' ? '' : value;
        rename();
    },
});

const festivalOptions = computed(() => [...FESTIVALS.map((one) => ({ value: one, label: __(one) })), { value: 'other', label: __('Other') }]);
const occasionOptions = computed(() => [{ value: '', label: __('None') }, ...OCCASIONS.map((one) => ({ value: one, label: __(one) }))]);
const outletOptions = computed(() => page.outlets.map((one) => ({ value: one.id, label: one.name })));
const dayOptions = computed(() => DAYS.map((day) => ({ value: day, label: dayLabel(day) })));

/** The name follows the goal's choices until staff type their own. */
function rename(): void {
    if (!nameEdited.value) {
        plan.name = defaultName(plan.goal, details);
    }
}

const quietLine = computed(() => {
    const hours = quietHoursText(details);

    return hours && details.days.length ? __('The offer works at :hours, :days.', { hours, days: daysText(details.days) }) : null;
});
</script>

<template>
    <p v-if="page.editing" class="form-note" data-test="editing-note">
        <IconInfoCircle aria-hidden="true" />
        <span>
            <b>{{ __('Editing :name.', { name: page.editing.name }) }}</b>
            {{
                page.editing.nextAt
                    ? __('Changes apply from the next send, :at. Sends already made stay as they were.', { at: momentText(page.editing.nextAt) })
                    : plan.ends_on
                      ? __('Changes apply now. It runs until :date.', { date: formatLongDate(plan.ends_on) })
                      : __('Changes apply now.')
            }}
        </span>
    </p>

    <div v-if="page.cover && !oneOff" class="form-note" data-test="cover-note">
        <IconInfoCircle aria-hidden="true" />
        <div class="cov">
            <span>
                <b>{{ __(':name already messages these members :when.', { name: page.cover.name, when: coverWhenText(page.cover.trigger) }) }}</b>
                {{ __('A one-off leaves out members it messaged in the last 14 days.') }}
            </span>
            <span class="cov-acts">
                <Link :href="`/automations/${page.cover.id}`" class="page-btn page-btn--sec page-btn--sm" data-test="cover-edit">{{ __('Edit :name', { name: page.cover.name }) }}</Link>
                <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="cover-one-off" @click="oneOff = true">{{ __('Create One-Off Campaign') }}</button>
            </span>
        </div>
    </div>

    <FormSection :title="__('Goal')">
        <div class="goal-row">
            <span class="goal-chip" data-test="goal-name">{{ goal.name }}</span>
            <button v-if="!page.editing" type="button" class="lnk-btn" data-test="change-goal" @click="emit('changeGoal')">{{ __('Change goal') }}</button>
        </div>
        <p class="fld-hint">{{ __('Tracks :what.', { what: judgedOn(goal.judge) }) }}</p>
        <p v-if="kept.length" class="form-note mb-0!" data-test="kept-note">
            <IconInfoCircle aria-hidden="true" />
            <span>
                {{ __('Kept from before: :what. The segment, offer and message were set for this goal.', { what: kept.join(', ') }) }}
                <button type="button" class="lnk-btn" data-test="start-fresh" @click="freshGoal">{{ __('Start fresh') }}</button>
            </span>
        </p>
    </FormSection>

    <FormSection :title="__('Campaign Name')">
        <FormField :label="__('Campaign name')" for="campaign-name" bare :error="error('name')">
            <input
                id="campaign-name"
                v-model="plan.name"
                class="inp w-full"
                maxlength="120"
                autocomplete="off"
                :aria-invalid="!!error('name') || undefined"
                data-test="campaign-name"
                @input="nameEdited = true"
            />
        </FormField>
    </FormSection>

    <FormSection v-if="plan.goal === 'quiet_time'" :title="__('Quiet Time')" :description="__('The offer works only in these hours.')">
        <SegmentedSwitch
            v-model="custom"
            :options="[
                { value: 'dayparts', label: __('Dayparts') },
                { value: 'custom', label: __('Custom Hours') },
            ]"
            :aria-label="__('Quiet time')"
            class="self-start"
        />
        <div v-if="custom === 'custom'" class="dp-custom">
            <FormField :label="__('From')" for="hours-from">
                <Dropdown id="hours-from" :model-value="details.hours_from ?? ''" @update:model-value="(value) => (details.hours_from = value as string)" :options="HALF_HOURS" :aria-label="__('From')" class="w-40!" test-id="hours-from" />
            </FormField>
            <FormField :label="__('To')" for="hours-to">
                <Dropdown id="hours-to" :model-value="details.hours_to ?? ''" @update:model-value="(value) => (details.hours_to = value as string)" :options="HALF_HOURS" :aria-label="__('To')" class="w-40!" test-id="hours-to" />
            </FormField>
        </div>
        <div v-else class="dplist" :class="{ 'is-bad': !!error('details.dayparts') }" role="group" :aria-label="__('Dayparts')" data-test="dayparts">
            <div class="dplist-h"><span /><span>{{ __('Daypart') }}</span><span>{{ __('Hours') }}</span></div>
            <button
                v-for="one in DAYPARTS"
                :key="one.key"
                type="button"
                class="dp-row"
                :class="{ on: details.dayparts.includes(one.key) }"
                :aria-pressed="details.dayparts.includes(one.key)"
                :data-test="`daypart-${one.key}`"
                @click="toggleDaypart(one.key)"
            >
                <span class="dp-chk" aria-hidden="true" />
                <span class="dp-name"><b>{{ daypartLabel(one.key) }}</b></span>
                <span class="dp-hrs tabular-nums">{{ __(':from to :to', { from: clockText(one.from), to: clockText(one.to) }) }}</span>
            </button>
        </div>
        <p v-if="error('details.dayparts') || error('details.hours_to')" class="fld-err" role="alert">{{ error('details.dayparts') ?? error('details.hours_to') }}</p>
        <FormField :label="__('On These Days')" :error="error('details.days')">
            <ChoiceChips v-model="details.days" :options="dayOptions" :label="__('Days of the week')" :invalid="!!error('details.days')" test-id="day" />
        </FormField>
        <p v-if="quietLine" class="form-note" data-test="quiet-line"><IconInfoCircle aria-hidden="true" />{{ quietLine }}</p>
    </FormSection>

    <FormSection v-if="plan.goal === 'one_outlet'" :title="__('Outlet')" :description="__('Members whose preferred outlet is this one, from where they order.')">
        <FormField :label="__('Outlet')" for="goal-outlet" bare :error="error('details.outlet')">
            <Dropdown
                id="goal-outlet"
                :model-value="details.outlet ?? ''"
                :options="outletOptions"
                :placeholder="page.outlets.length ? __('Choose an outlet') : __('No outlets in the Member facts yet')"
                :aria-label="__('Outlet')"
                :invalid="!!error('details.outlet')"
                searchable
                class="w-full max-w-110"
                test-id="goal-outlet"
                @update:model-value="(value) => ((details.outlet = value as string), rename())"
            />
        </FormField>
    </FormSection>

    <FormSection v-if="plan.goal === 'festive'" :title="__('Festival')">
        <SegmentedSwitch v-model="festival" :options="festivalOptions" :aria-label="__('Festival')" class="self-start" data-test="festival" />
        <p v-if="error('details.festival') && !details.festival_other" class="fld-err" role="alert">{{ error('details.festival') }}</p>
        <div v-if="details.festival_other" class="fld-trio">
            <FormField :label="__('Festival Name')" for="festival-name" :error="error('details.festival')">
                <input
                    id="festival-name"
                    v-model="details.festival"
                    class="inp"
                    maxlength="60"
                    :placeholder="__('For example, Ramadan or Thaipusam')"
                    data-test="festival-name"
                    @input="rename"
                />
            </FormField>
            <FormField :label="__('Date This Year')" for="festival-date" :error="error('details.festival_date')">
                <DateField id="festival-date" :label="__('Date This Year')" v-model="details.festival_date" data-test="festival-date" />
            </FormField>
            <FormField :label="__('Date Last Year')" for="festival-last" optional>
                <DateField id="festival-last" :label="__('Date Last Year')" v-model="details.festival_last" data-test="festival-last" />
            </FormField>
        </div>
        <p v-if="details.festival_other" class="fld-hint">
            {{ __('Dates for the four festivals above are built in. Enter dates for other festivals to compare year on year, or leave last year blank to compare against the prior 4 weeks.') }}
        </p>
        <p class="fld-hint">{{ __('Send about 2 weeks before.') }}</p>
    </FormSection>

    <FormSection v-else :title="__('Occasion')" optional :description="__('Tag a festive campaign to compare it with the same occasion next year.')">
        <FormField :label="__('Occasion')" for="occasion" bare>
            <Dropdown
                id="occasion"
                :model-value="details.occasion ?? ''"
                :options="occasionOptions"
                :aria-label="__('Occasion')"
                class="w-72!"
                test-id="occasion"
                @update:model-value="(value) => (details.occasion = value === '' ? null : (value as string))"
            />
        </FormField>
    </FormSection>
</template>
