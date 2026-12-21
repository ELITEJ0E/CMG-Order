<script setup lang="ts">
import { IconAlertCircle, IconTrash } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import AffixInput from '@/components/form/AffixInput.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import type { DropdownOption } from '@/components/form/types';
import { __ } from '@/i18n';
import { channelLabel } from '@/members';
import { factGroupLabel, factGroups, factLabel, operatorLabel, options, valueKind, windowLabel } from '@/segments';
import type { CatalogueFact, Channel, FactKey, FactWindow, OperatorKey, SegmentChoices, SegmentCondition } from '@/types/cdp';

/**
 * One condition as a row of the form kit (the Pattern Kit's `.cond-row`, CDP hi-fi v1.0 `builder.html`): its lead
 * ("If", "And", "Or"), the fact, the comparison, the value, and a bin. The prototype's three dropdowns hold the CDP's
 * richer rules: a number takes its unit in the box (RM, %, days, points), "between" two boxes, "is" and "is not" a list
 * with a box per choice, and a window of days takes the value's place when there is no value, else a line under it.
 */
const props = defineProps<{
    /** The word before the condition: "If", "And", "Or". */
    lead: string;
    catalogue: CatalogueFact[];
    choices: SegmentChoices;
    presetDays: number[];
    readOnly: boolean;
    /** False on the rule's only condition, whose bin is off: a Segment needs at least one (`builder.html`, HITL 24). */
    removable?: boolean;
    /** The condition's errors from the server, by what is wrong: '', fact, operator, value or days. */
    errors: Partial<Record<'' | 'fact' | 'operator' | 'value' | 'days', string>>;
    testId: string;
}>();

const condition = defineModel<SegmentCondition>({ required: true });

defineEmits<{ remove: [] }>();

const fact = computed(() => props.catalogue.find((entry) => entry.key === condition.value.fact) as CatalogueFact);
const windowKind = computed<FactWindow>(() => fact.value.operators.find((operator) => operator.key === condition.value.operator)?.window ?? 'none');
const kind = computed(() => valueKind(condition.value));

const factOptions = computed<DropdownOption<FactKey>[]>(() =>
    factGroups.flatMap((group) => group.facts.map((key) => ({ value: key, label: factLabel(key), group: factGroupLabel(group.key) }))),
);
const operatorOptions = computed<DropdownOption<OperatorKey>[]>(() => fact.value.operators.map((operator) => ({ value: operator.key, label: operatorLabel(operator.key) })));

/** The values on offer, and any the condition already has that the Tenant's facts no longer show. */
const offered = computed<DropdownOption<string | number>[]>(() => {
    const listed = options(condition.value.fact, props.choices);
    const chosen = Array.isArray(condition.value.value) ? (condition.value.value as (string | number)[]) : [];
    const missing = chosen.filter((value) => !listed.some((option) => option.value === value)).map((value) => ({ value, label: String(value) }));

    return [...listed, ...missing];
});

const channelOptions = computed<DropdownOption<string>[]>(() => props.choices.consentChannels.map((channel) => ({ value: channel, label: channelLabel(channel as Channel) })));

/** A sensible start for a fact and operator: the first operator, a 28-day window where one is needed. */
function fresh(key: FactKey, operator?: OperatorKey, previous?: SegmentCondition): SegmentCondition {
    const entry = props.catalogue.find((candidate) => candidate.key === key) as CatalogueFact;
    const chosen = entry.operators.find((candidate) => candidate.key === operator) ?? entry.operators[0];
    const next: SegmentCondition = { fact: key, operator: chosen.key };
    const kindOfNext = valueKind(next);
    const previousNumber = typeof previous?.value === 'number' ? previous.value : Array.isArray(previous?.value) && typeof previous.value[0] === 'number' ? previous.value[0] : null;

    if (kindOfNext === 'options') {
        // "is" to "is not" keeps the values chosen.
        next.value = previous !== undefined && valueKind(previous) === 'options' && Array.isArray(previous.value) ? ([...previous.value] as string[] | number[]) : [];
    } else if (kindOfNext === 'consent') {
        next.value = 'sms';
    } else if (kindOfNext !== 'none') {
        const start = previousNumber ?? (kindOfNext === 'percent' ? 90 : kindOfNext === 'money' ? 5000 : 1);
        next.value = chosen.key === 'between' ? [start, start] : start;
    }

    if (chosen.window === 'required') {
        next.days = previous?.days ?? 28;
    } else if (chosen.window === 'optional' && previous?.days !== undefined) {
        next.days = previous.days;
    }

    return next;
}

const factModel = computed<FactKey>({
    get: () => condition.value.fact,
    set: (key) => {
        if (key !== condition.value.fact) {
            condition.value = fresh(key);
        }
    },
});

const operatorModel = computed<OperatorKey>({
    get: () => condition.value.operator,
    set: (operator) => {
        if (operator !== condition.value.operator) {
            condition.value = fresh(condition.value.fact, operator, condition.value);
        }
    },
});

/** Money is typed in ringgit and kept in sen. */
const scale = computed(() => (kind.value === 'money' ? 100 : 1));

function numberAt(index: number): string {
    const value = condition.value.value;
    const number = Array.isArray(value) ? value[index] : value;

    return typeof number === 'number' ? String(number / scale.value) : typeof number === 'string' ? number : '';
}

function setNumber(index: number, typed: string | number): void {
    const text = String(typed);
    const number = text.trim() === '' ? Number.NaN : Math.round(Number(text) * scale.value);
    // A number the server will refuse is kept as typed, so its error shows on this row.
    const value = Number.isNaN(number) ? (text as unknown as number) : number;

    if (condition.value.operator === 'between') {
        const range = [...((condition.value.value as number[]) ?? [0, 0])];
        range[index] = value;
        condition.value = { ...condition.value, value: range };
    } else {
        condition.value = { ...condition.value, value };
    }
}

const numberModels = [0, 1].map((index) =>
    computed<string>({
        get: () => numberAt(index),
        set: (typed) => setNumber(index, typed),
    }),
);
const firstNumber = numberModels[0];
const secondNumber = numberModels[1];

const optionsModel = computed<(string | number)[]>({
    get: () => (Array.isArray(condition.value.value) ? (condition.value.value as (string | number)[]) : []),
    set: (chosen) => {
        condition.value = { ...condition.value, value: chosen as string[] | number[] };
    },
});

const channelModel = computed<string>({
    get: () => String(condition.value.value ?? ''),
    set: (channel) => {
        condition.value = { ...condition.value, value: channel };
    },
});

function isPreset(days: number | undefined): boolean {
    return days !== undefined && props.presetDays.includes(days) && days <= fact.value.maxDays;
}

/**
 * Custom stays chosen once picked, even while its number matches a preset (typing 28 keeps the box open); a number
 * no preset has opens as custom.
 */
const customPicked = ref(condition.value.days !== undefined && !isPreset(condition.value.days));

const daysChoice = computed<string>({
    get: () => {
        const days = condition.value.days;

        if (days === undefined) {
            return 'ever';
        }

        return customPicked.value || !isPreset(days) ? 'custom' : String(days);
    },
    set: (choice) => {
        const next = { ...condition.value };
        customPicked.value = choice === 'custom';

        if (choice === 'ever') {
            delete next.days;
        } else if (choice === 'custom') {
            next.days = condition.value.days ?? 45;
        } else {
            next.days = Number(choice);
        }

        condition.value = next;
    },
});

// A new fact starts on its own window, not the custom box.
watch(
    () => condition.value.fact,
    () => {
        customPicked.value = condition.value.days !== undefined && !isPreset(condition.value.days);
    },
);

const daysOptions = computed<DropdownOption<string>[]>(() => [
    ...(windowKind.value === 'optional' ? [{ value: 'ever', label: __('all time') }] : []),
    ...props.presetDays.filter((preset) => preset <= fact.value.maxDays).map((days) => ({ value: String(days), label: __(':days days', { days }) })),
    { value: 'custom', label: __('Custom') },
]);

const customDays = computed<string>({
    get: () => (condition.value.days === undefined ? '' : String(condition.value.days)),
    set: (typed) => {
        const text = String(typed);
        condition.value = { ...condition.value, days: text.trim() === '' ? (text as unknown as number) : Number(text) };
    },
});

const numeric = computed(() => ['count', 'money', 'percent', 'gapDays', 'points'].includes(kind.value));
const step = computed(() => (kind.value === 'money' ? '0.01' : '1'));
const max = computed(() => fact.value.maxNumber / scale.value);
const prefix = computed(() => (kind.value === 'money' ? 'RM' : undefined));
const suffix = computed(() => ({ money: '', percent: '%', gapDays: __('days'), points: __('points'), count: '', options: '', consent: '', none: '' })[kind.value] || undefined);

/** With no value to type, the window takes the value's place ("Last Visit in the last 28 days"); a custom number of days goes on the line under it. */
const windowInline = computed(() => windowKind.value !== 'none' && kind.value === 'none');
</script>

<template>
    <div class="cond-row" :data-test="testId">
        <span class="cond-op">{{ lead }}</span>

        <Dropdown
            v-model="factModel"
            :options="factOptions"
            :aria-label="__('Fact')"
            searchable
            :disabled="readOnly"
            :invalid="!!errors.fact"
            test-id="condition-fact"
        />
        <Dropdown v-model="operatorModel" :options="operatorOptions" :aria-label="__('Comparison')" :disabled="readOnly" :invalid="!!errors.operator" test-id="condition-operator" />

        <div class="cond-v">
            <template v-if="numeric">
                <AffixInput
                    v-model="firstNumber"
                    :prefix="prefix"
                    :suffix="suffix"
                    min="0"
                    :max="max"
                    :step="step"
                    :disabled="readOnly"
                    :invalid="!!errors.value"
                    :aria-label="__('Value')"
                    data-test="condition-value"
                />
                <template v-if="condition.operator === 'between'">
                    <span class="cond-and">{{ __('and') }}</span>
                    <AffixInput
                        v-model="secondNumber"
                        :prefix="prefix"
                        :suffix="suffix"
                        min="0"
                        :max="max"
                        :step="step"
                        :disabled="readOnly"
                        :invalid="!!errors.value"
                        :aria-label="__('Second value')"
                        data-test="condition-value-to"
                    />
                </template>
            </template>
            <Dropdown
                v-else-if="kind === 'options'"
                v-model="optionsModel"
                :options="offered"
                multiple
                :searchable="offered.length > 8"
                :placeholder="offered.length === 0 ? __('No values yet') : __('Choose…')"
                :aria-label="factLabel(condition.fact)"
                :disabled="readOnly"
                :invalid="!!errors.value"
                test-id="condition-options"
            />
            <Dropdown
                v-else-if="kind === 'consent'"
                v-model="channelModel"
                :options="channelOptions"
                :aria-label="__('Channel')"
                :disabled="readOnly"
                :invalid="!!errors.value"
                test-id="condition-channel"
            />
            <Dropdown v-else-if="windowInline" v-model="daysChoice" :options="daysOptions" :aria-label="__('Window')" :disabled="readOnly" :invalid="!!errors.days" test-id="condition-window" />
        </div>

        <button
            v-if="!readOnly"
            type="button"
            class="cond-del"
            :class="{ 'is-off': removable === false }"
            :aria-disabled="removable === false || undefined"
            :aria-label="__('Remove this condition')"
            :title="removable === false ? __('A segment needs at least one condition') : __('Remove this condition')"
            data-test="remove-condition"
            @click="removable !== false && $emit('remove')"
        >
            <IconTrash aria-hidden="true" />
        </button>
        <span v-else />

        <div v-if="windowKind !== 'none' && (!windowInline || daysChoice === 'custom')" class="cond-more">
            <template v-if="!windowInline">
                <span>{{ windowKind === 'optional' ? __('over') : condition.fact === 'points_expiring' ? __('in the next') : __('in the last') }}</span>
                <Dropdown v-model="daysChoice" :options="daysOptions" :aria-label="__('Window')" :disabled="readOnly" :invalid="!!errors.days" test-id="condition-window" />
            </template>
            <AffixInput
                v-if="daysChoice === 'custom'"
                v-model="customDays"
                :suffix="windowLabel(condition.fact)"
                min="1"
                :max="fact.maxDays"
                :disabled="readOnly"
                :invalid="!!errors.days"
                :aria-label="__('Number of days')"
                data-test="condition-days"
            />
        </div>

        <p v-for="(message, part) in errors" :key="part" class="fld-err cond-err" role="alert" data-test="condition-error"><IconAlertCircle aria-hidden="true" />{{ message }}</p>
    </div>
</template>
